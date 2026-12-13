@extends('layouts.app')

@php
    $judul = $museum !== null ? $museum['nama'] . ' — Museum Sumatera' : 'Museum tidak ditemukan — Museum Sumatera';

    // JSON-LD schema.org (materi P3). Bidang yang datanya tidak ada dihilangkan,
    // bukan diisi null.
    $jsonLd = null;
    if ($museum !== null) {
        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Museum',
            'name' => $museum['nama'],
            'description' => $museum['deskripsi'],
            'address' => $museum['alamat'] ? [
                '@type' => 'PostalAddress',
                'streetAddress' => $museum['alamat'],
                'addressLocality' => $museum['kota'],
                'addressRegion' => $museum['provinsi'],
            ] : null,
            'geo' => ($museum['lat'] !== null && $museum['lon'] !== null) ? [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $museum['lat'],
                'longitude' => (float) $museum['lon'],
            ] : null,
        ], fn ($v) => $v !== null);
    }
@endphp

@section('title', $judul)

@if ($jsonLd !== null)
    @push('head')
        <script type="application/ld+json">
            {!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
        </script>
    @endpush
@endif

@section('content')
    @if (! empty($offline))
        <div class="page-message">
            <p class="section-sub">Basis data tidak terjangkau</p>
            <h1>Catatan museum belum dapat dimuat</h1>
            <p>
                Halaman ini membaca data dari Apache Jena Fuseki, dan sambungan ke basis
                data sedang gagal. Coba muat ulang setelah basis data museum tersedia.
            </p>
            <div class="hero-actions">
                <a class="btn" href="/katalog">Kembali ke katalog</a>
                <a class="btn btn-ghost" href="/">Beranda</a>
            </div>
        </div>
    @else
        @php($fotoUtama = $gallery[0] ?? null)

        {{-- 1 & 2. Foto utama, nama, kota · provinsi, tahun berdiri --}}
        <article class="museum-hero">
            <figure class="museum-hero-photo">
                <img src="{{ $fotoUtama['url'] ?? '/images/placeholder-museum.svg' }}"
                     alt="{{ $fotoUtama['alt'] ?? 'Foto ' . $museum['nama'] }}"
                     loading="eager">
            </figure>

            <div class="museum-hero-body">
                <a class="museum-back" href="/katalog">← Katalog</a>

                <p class="museum-place">
                    {{ collect([$museum['kota'], $museum['provinsi']])->filter()->join(' · ') ?: 'Lokasi tidak tercatat' }}
                </p>

                <h1>{{ $museum['nama'] }}</h1>

                <div class="museum-meta">
                    @if ($museum['tahun'] !== null)
                        <span class="meta-item">Berdiri <strong>{{ $museum['tahun'] }}</strong></span>
                    @endif
                    @if ($museum['era'])
                        <span class="meta-item">Era <strong>{{ $museum['era'] }}</strong></span>
                    @endif
                    @if ($museum['bab'] !== null && $museum['judulBab'])
                        <span class="meta-item">Bab {{ $museum['bab'] }} · {{ $museum['judulBab'] }}</span>
                    @endif
                </div>

                {{-- 3. Chip tema, chip kategori koleksi, lencana verifikasi --}}
                <div class="museum-badges">
                    <span class="verifikasi {{ $museum['verifikasi'] === 'terverifikasi' ? 'is-ok' : 'is-warn' }}">
                        {{ $museum['verifikasi'] === 'terverifikasi' ? 'Terverifikasi' : 'Perlu verifikasi' }}
                    </span>
                    @foreach ($museum['tema'] as $t)
                        <span class="chip">{{ $t }}</span>
                    @endforeach
                    @foreach ($museum['kategori'] as $k)
                        <span class="chip chip-koleksi">{{ $k }}</span>
                    @endforeach
                </div>

                {{-- 4. Deskripsi --}}
                @if ($museum['deskripsi'])
                    <p class="museum-desc">{{ $museum['deskripsi'] }}</p>
                @endif
            </div>
        </article>

        {{-- Papan ringkas: angkanya dihitung dari data yang sudah dimuat, bukan ditulis tangan. --}}
        <section class="museum-ringkas">
            @if ($museum['ukuranKoleksi'] !== null)
                <div class="ringkas-item ringkas-aksen">
                    <span class="ringkas-nilai">{{ number_format($museum['ukuranKoleksi'], 0, ',', '.') }}</span>
                    <span class="ringkas-label">Ukuran koleksi</span>
                </div>
            @endif
            <div class="ringkas-item">
                <span class="ringkas-nilai">{{ count($exhibits) }}</span>
                <span class="ringkas-label">Isi pameran</span>
            </div>
            <div class="ringkas-item">
                <span class="ringkas-nilai">{{ count($gallery) }}</span>
                <span class="ringkas-label">Foto galeri</span>
            </div>
            <div class="ringkas-item">
                <span class="ringkas-nilai">{{ count($sources) }}</span>
                <span class="ringkas-label">Sumber acuan</span>
            </div>
        </section>

        {{-- 5. Sejarah --}}
        @if ($museum['sejarah'])
            <section class="museum-section">
                <h2>Sejarah</h2>
                @foreach (preg_split('/\n{2,}/', $museum['sejarah']) as $paragraf)
                    <p>{{ trim($paragraf) }}</p>
                @endforeach
            </section>
        @endif

        {{-- 5b. Fasilitas: hanya ada di sebagian kecil museum, jadi muncul bersyarat. --}}
        @if (! empty($museum['fasilitas']))
            <section class="museum-section">
                <h2>Fasilitas</h2>
                <ul class="fasilitas-list">
                    @foreach ($museum['fasilitas'] as $f)
                        <li>{{ $f }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- 6. Isi pameran --}}
        @if ($exhibits !== [])
            <section class="museum-section">
                <h2>Isi pameran</h2>
                <ol class="exhibit-list">
                    @foreach ($exhibits as $i => $ex)
                        @php($meta = collect([$ex['periode'] ?? null, $ex['asal'] ?? null, $ex['bahan'] ?? null])->filter()->join(' · '))
                        <li>
                            <span class="exhibit-number">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <div>
                                <h3>{{ $ex['judul'] }}</h3>
                                @if (! empty($ex['andalan']))
                                    <span class="lencana-andalan">Benda andalan</span>
                                @endif
                                @if ($meta !== '')
                                    <p class="exhibit-meta">{{ $meta }}</p>
                                @endif
                                @if (! empty($ex['deskripsi']))
                                    <p class="exhibit-desc">{{ $ex['deskripsi'] }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        {{-- 7. Galeri: foto, kredit, lisensi, latar belakang, poin pengamatan --}}
        @if ($gallery !== [])
            <section class="museum-section">
                <div class="section-head-inline">
                    <h2>Galeri</h2>
                    <span class="section-sub">{{ count($gallery) }} foto</span>
                </div>

                <div class="gallery-grid">
                    @foreach ($gallery as $g)
                        <figure class="gallery-card">
                            <img src="{{ $g['url'] }}"
                                 alt="{{ $g['alt'] ?? $g['judul'] ?? 'Foto ' . $museum['nama'] }}"
                                 loading="lazy">

                            <figcaption>
                                <div class="gallery-head">
                                    <span class="gallery-index">Foto {{ str_pad((string) $g['index'], 2, '0', STR_PAD_LEFT) }}</span>
                                    @if ($g['periode'])
                                        <span class="gallery-period">{{ $g['periode'] }}</span>
                                    @endif
                                </div>

                                @if ($g['judul'])
                                    <h3>{{ $g['judul'] }}</h3>
                                @endif

                                @if ($g['keterangan'])
                                    <p class="gallery-caption">{{ $g['keterangan'] }}</p>
                                @endif

                                @if ($g['latar'])
                                    <p class="gallery-bg">{{ $g['latar'] }}</p>
                                @endif

                                @if ($g['detail'] !== [])
                                    <ul class="gallery-detail">
                                        @foreach ($g['detail'] as $butir)
                                            <li>{{ $butir }}</li>
                                        @endforeach
                                    </ul>
                                @endif

                                <p class="gallery-credit">
                                    Foto: {{ $g['kredit'] ?: 'tidak tercatat' }}
                                    @if ($g['lisensi'])
                                        ·
                                        @if ($g['lisensiUrl'])
                                            <a href="{{ $g['lisensiUrl'] }}" target="_blank" rel="noreferrer noopener">{{ $g['lisensi'] }}</a>
                                        @else
                                            {{ $g['lisensi'] }}
                                        @endif
                                    @endif
                                    @if ($g['sumberFoto'])
                                        · <a href="{{ $g['sumberFoto'] }}" target="_blank" rel="noreferrer noopener">sumber</a>
                                    @endif
                                </p>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- 8. Benang merah --}}
        @if ($related !== [])
            <section class="museum-section">
                <h2>Benang merah</h2>
                <p class="section-sub">
                    Hubungan ini dihitung dari graf lewat query <code>CONSTRUCT</code>, bukan
                    dikarang di halaman.
                </p>

                <ul class="related-list">
                    @foreach ($related as $r)
                        <li>
                            <a class="related-card" href="/museum/{{ $r['slug'] }}">
                                <span class="related-name">{{ $r['nama'] }}</span>
                                <span class="related-score">kekuatan {{ $r['skor'] }}</span>
                                <span class="related-reason">Karena {{ implode(', ', $r['alasan']) }}.</span>
                                <span class="related-go">Buka halaman museum →</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- 9. Sumber catatan --}}
        @if ($sources !== [])
            <section class="museum-section">
                <h2>Sumber catatan</h2>
                <ul class="source-list">
                    @foreach ($sources as $s)
                        <li>
                            <a href="{{ $s['url'] }}" target="_blank" rel="noreferrer noopener">{{ $s['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- 10. Lokasi: peta mini memakai partial yang sama dengan /peta --}}
        @if ($museum['lat'] !== null && $museum['lon'] !== null)
            <section class="museum-section">
                <div class="section-head-inline">
                    <h2>Lokasi</h2>
                    <a class="section-link" href="/peta?province={{ urlencode((string) $museum['provinsi']) }}">Lihat di peta →</a>
                </div>

                <div class="museum-peta-mini">
                    @include('partials.peta-svg', [
                        'titik' => [[
                            'slug' => $museum['slug'],
                            'nama' => $museum['nama'],
                            'kota' => (string) $museum['kota'],
                            'provinsi' => (string) $museum['provinsi'],
                            'tema' => $museum['tema'],
                            'bab' => $museum['bab'],
                            'lat' => (float) $museum['lat'],
                            'lon' => (float) $museum['lon'],
                        ]],
                        'sorot' => $museum['slug'],
                        'kecil' => true,
                    ])
                </div>

                <p class="section-sub">
                    {{ $museum['alamat'] ?: 'Alamat tidak tercatat' }} ·
                    {{ number_format((float) $museum['lat'], 4) }}, {{ number_format((float) $museum['lon'], 4) }}
                </p>
            </section>
        @endif

        {{-- 11. Unduh Turtle --}}
        <section class="museum-section">
            <a class="btn" href="/museum/{{ $museum['slug'] }}.ttl">Unduh Turtle</a>
        </section>
    @endif
@endsection
