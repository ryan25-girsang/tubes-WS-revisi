@extends('layouts.app')

@section('title', 'Peta — Museum Sumatera')

@section('content')
    <section class="peta-page">
        <h1>Peta Museum Sumatera</h1>
        <p class="peta-intro">
            Setiap titik di peta adalah satu museum. Klik titiknya untuk melihat nama dan
            tautan ke halaman museum, atau pilih dari daftar di bawah. Museum yang lokasinya
            belum tercatat tidak muncul di peta.
        </p>

        @if ($error)
            <p class="peta-error" role="alert">{{ $error }}</p>
        @else
            {{-- Filter provinsi: form GET biasa, tanpa JavaScript. Pilihannya dari graf. --}}
            <form class="peta-filter" method="GET" action="/peta" role="group" aria-label="Saring peta menurut provinsi">
                <div class="peta-filter-field">
                    <label for="filter-provinsi">Provinsi</label>
                    <select id="filter-provinsi" name="provinsi">
                        <option value="">Semua provinsi</option>
                        @foreach ($provinsi as $p)
                            <option value="{{ $p }}" @selected($dipilih === $p)>{{ $p }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="peta-filter-aksi">
                    <button type="submit">Terapkan</button>
                    @if ($dipilih !== null)
                        <a href="/peta">Bersihkan</a>
                    @endif
                </div>
            </form>

            @if ($dipilih !== null)
                <p class="peta-aktif">
                    Menampilkan museum di provinsi <strong>{{ $dipilih }}</strong>.
                </p>
            @endif

            <div id="peta-map" class="peta-map" role="region" aria-label="Peta lokasi museum di Sumatera"></div>
            <p id="peta-note" class="peta-note" role="status" hidden></p>

            <div class="peta-daftar-head">
                <h2>
                    Daftar museum <span class="peta-count">({{ count($points) }})</span>
                </h2>
                <p class="peta-daftar-sub">
                    @if ($dipilih !== null)
                        Hanya museum di {{ $dipilih }}. Pilih nama museum untuk membuka halaman detailnya.
                    @else
                        Pilih nama museum untuk membuka halaman detailnya.
                    @endif
                </p>
            </div>

            @if (count($points) === 0)
                <p class="peta-empty">
                    Belum ada museum berkoordinat di basis data
                    @if ($dipilih !== null)
                        untuk provinsi {{ $dipilih }}
                    @endif
                    .
                </p>
            @else
                <ul class="peta-list">
                    @foreach ($points as $titik)
                        <li>
                            <a class="peta-item" href="/museum/{{ $titik['slug'] }}">
                                <span class="peta-item-nama">{{ $titik['nama'] }}</span>
                                @if ($titik['kota'])
                                    <span class="peta-item-kota">{{ $titik['kota'] }}</span>
                                @endif
                                <span class="peta-item-aksi">Lihat museum <span aria-hidden="true">→</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>

    @unless ($error)
        <script type="application/json" id="peta-data">@json($points)</script>
        <script type="module">
            const L = window.L;
            const mapEl = document.getElementById('peta-map');
            const note = document.getElementById('peta-note');

            function tampilkanCatatan(teks) {
                note.textContent = teks;
                note.hidden = false;
            }

            if (!L) {
                tampilkanCatatan('Pustaka peta tidak termuat. Daftar museum di bawah tetap dapat dipakai.');
            } else {
                const points = JSON.parse(document.getElementById('peta-data').textContent);

                const map = L.map(mapEl).setView([0.5, 102], 6);

                const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 18,
                    attribution: '&copy; kontributor OpenStreetMap',
                }).addTo(map);

                let tileGagal = false;
                tiles.on('tileerror', () => {
                    if (tileGagal) return;
                    tileGagal = true;
                    tampilkanCatatan('Gambar peta dasar tidak dapat dimuat (mungkin tidak ada internet). Pin dan daftar museum tetap tampil.');
                });

                const ikon = L.divIcon({
                    className: 'peta-pin',
                    iconSize: [18, 18],
                    iconAnchor: [9, 9],
                    popupAnchor: [0, -10],
                });

                const penanda = [];

                for (const p of points) {
                    // Popup dibuat dengan DOM, bukan HTML string, supaya nama museum tidak bisa menyisipkan markup.
                    const isi = document.createElement('div');
                    isi.className = 'peta-popup';

                    const nama = document.createElement('strong');
                    nama.textContent = p.nama;
                    isi.appendChild(nama);

                    if (p.kota) {
                        const kota = document.createElement('div');
                        kota.textContent = p.kota;
                        isi.appendChild(kota);
                    }

                    const tautan = document.createElement('a');
                    tautan.href = '/museum/' + encodeURIComponent(p.slug);
                    tautan.textContent = 'Lihat museum';
                    isi.appendChild(tautan);

                    penanda.push(L.marker([p.lat, p.lon], { icon: ikon, title: p.nama }).addTo(map).bindPopup(isi));
                }

                // Saat filter provinsi aktif, peta dipusatkan ke museum yang tersisa
                // supaya tidak tampak kosong di tengah Sumatera.
                if (points.length > 0 && document.querySelector('.peta-aktif')) {
                    const batas = L.latLngBounds(points.map((p) => [p.lat, p.lon]));
                    map.fitBounds(batas, { padding: [48, 48], maxZoom: 10 });
                }
            }
        </script>
    @endunless
@endsection
