@extends('layouts.app')

@section('title', 'Peta — Museum Sumatera')

@section('content')
    <section class="peta-page">
        <h1>Peta Museum Sumatera</h1>
        <p class="peta-intro">
            Setiap pin adalah satu museum. Letaknya dibaca dari graf pengetahuan lewat
            <code>sdp:latitude</code> dan <code>sdp:longitude</code>, bukan dari daftar koordinat di kode.
        </p>

        @if ($error)
            <p class="peta-error" role="alert">{{ $error }}</p>
        @else
            <div id="peta-map" class="peta-map" role="region" aria-label="Peta lokasi museum di Sumatera"></div>
            <p id="peta-note" class="peta-note" role="status" hidden></p>

            <h2>Daftar museum <span class="peta-count">({{ count($points) }})</span></h2>

            @if (count($points) === 0)
                <p class="peta-empty">Belum ada museum dengan koordinat di basis data.</p>
            @else
                <ul class="peta-list">
                    @foreach ($points as $titik)
                        <li>
                            <a href="{{ url('/museum/' . $titik['slug']) }}">{{ $titik['nama'] }}</a>
                            @if ($titik['kota'])
                                <span class="peta-kota">{{ $titik['kota'] }}</span>
                            @endif
                            <span class="peta-koordinat">{{ number_format($titik['lat'], 4, '.', '') }}, {{ number_format($titik['lon'], 4, '.', '') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        {{-- Panel milik halaman ini sendiri: partials/query-panel sudah dihapus dari repo. --}}
        <details class="peta-query">
            <summary>Lihat query SPARQL halaman ini</summary>
            <pre>{{ $query }}</pre>
            <p>Museum yang koordinatnya kosong dilewati, tidak diganti 0.</p>
        </details>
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

                    L.marker([p.lat, p.lon], { icon: ikon, title: p.nama }).addTo(map).bindPopup(isi);
                }
            }
        </script>
    @endunless
@endsection
