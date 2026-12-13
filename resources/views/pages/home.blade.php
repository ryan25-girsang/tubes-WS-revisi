@extends('layouts.app')

@section('title', 'Museum Sumatera — Perjalanan dari Aceh ke Lampung')

@section('content')
    @php($heroFoto = $hero[0] ?? null)

    <div class="bento">
        <section class="hero">
            <figure class="hero-figure">
                <img src="{{ $heroFoto['url'] ?? '/images/placeholder-museum.svg' }}"
                     alt="{{ $heroFoto ? 'Foto ' . $heroFoto['nama'] : 'Gambar museum belum tersedia' }}"
                     loading="eager">
            </figure>

            <div class="hero-inner">
                <span class="hero-eyebrow">Pameran digital · Sepuluh provinsi</span>

                <h1>Perjalanan dari Aceh ke Lampung</h1>

                <p class="hero-lede">
                    Naskah di Banda Aceh, rumah adat di tepi Danau Toba, istana Melayu di Siak,
                    dan arca Sriwijaya di tepi Musi — tujuh bab, dari pelabuhan barat sampai
                    gerbang Selat Sunda.
                </p>

                {{-- Kotak pencarian: form GET biasa. Yang mencocokkan kata adalah
                     SearchFilter, dipanggil CatalogQueries di halaman katalog. --}}
                @include('partials.search-box', ['action' => '/cari'])

                <div class="hero-actions">
                    <a class="btn" href="/katalog">Jelajahi katalog</a>
                    <a class="btn btn-ghost" href="/peta">Lihat peta</a>
                </div>
            </div>
        </section>

        <div class="stats-row">
            <div class="stat stat-accent">
                <span class="stat-value">{{ $totals['museum'] ?? '—' }}</span>
                <span class="stat-label">Museum</span>
            </div>
            <div class="stat">
                <span class="stat-value">{{ $totals['provinsi'] ?? '—' }}</span>
                <span class="stat-label">Provinsi</span>
            </div>
            <div class="stat">
                <span class="stat-value">{{ $totals['tema'] ?? '—' }}</span>
                <span class="stat-label">Tema koleksi</span>
            </div>
            <div class="stat">
                <span class="stat-value">{{ $totals['bab'] ?? '—' }}</span>
                <span class="stat-label">Bab perjalanan</span>
            </div>
        </div>

        <div class="section-head">
            <div>
                <h2>Alur pameran</h2>
                <p class="section-sub">Tujuh bab, dari barat ke timur.</p>
            </div>
            <a class="section-link" href="/katalog">Lihat katalog lengkap →</a>
        </div>

        @foreach ($definitions as $index => $bab)
            <a class="chapter"
               href="/katalog?chapter={{ $index }}"
               data-unknown="{{ $counts === null ? 'true' : 'false' }}">
                <span class="chapter-number">{{ $roman[$index] }}</span>
                <h3 class="chapter-title">{{ $bab['judul'] }}</h3>
                <p class="chapter-province">{{ $bab['provinsi'] }}</p>
                <span class="chapter-count">
                    {{ $counts === null ? '—' : ($counts[$index] ?? 0) . ' museum' }}
                </span>
            </a>
        @endforeach

        @if ($counts === null)
            <p class="data-warning">
                Basis data museum sedang tidak dapat dihubungi. Alur bab tetap bisa dibaca,
                tetapi jumlah museum belum dapat dimuat.
            </p>
        @endif

        <div class="section-head">
            <div>
                <h2>Museum pilihan</h2>
                <p class="section-sub">Dipilih dari graf: yang koleksinya menyentuh tema terbanyak.</p>
            </div>
            <a class="section-link" href="/katalog">Semua museum →</a>
        </div>

        @forelse ($featured as $m)
            <a class="museum" href="/museum/{{ $m['slug'] }}">
                <div class="museum-photo">
                    <img src="{{ $m['foto'] !== '' ? $m['foto'] : '/images/placeholder-museum.svg' }}"
                         alt="Foto {{ $m['nama'] }}"
                         loading="lazy">
                </div>
                <div class="museum-body">
                    <p class="museum-place">
                        {{ collect([$m['kota'], $m['provinsi']])->filter()->join(' · ') ?: 'Lokasi tidak tercatat' }}
                    </p>
                    <h3 class="museum-title">{{ $m['nama'] }}</h3>
                    @if ($m['tema'] !== [])
                        <p class="museum-themes">{{ collect($m['tema'])->take(3)->join(' · ') }}</p>
                    @endif
                </div>
            </a>
        @empty
            <p class="data-warning">
                Daftar museum belum dapat dimuat karena basis data museum sedang tidak
                dapat dihubungi.
            </p>
        @endforelse
    </div>
@endsection
