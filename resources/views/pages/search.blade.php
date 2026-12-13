@extends('layouts.app')

@php
    use App\Http\Controllers\SearchController;

    $jumlah = $museum === null ? null : count($museum);
    $adaFilter = $filter['province'] !== null
        || $filter['theme'] !== null
        || $filter['era'] !== null
        || $filter['minYear'] !== null
        || $filter['chapter'] !== null;
@endphp

@section('title', 'Cari — Museum Sumatera')

@section('content')
    <div class="bento">
        <section class="catalog-head">
            <p class="catalog-eyebrow">Cari</p>
            <h1>Ketik apa saja yang kamu ingat</h1>
            <p class="catalog-lede">
                Pencarian mencocokkan nama, kota, provinsi, tema, era, deskripsi,
                alamat, dan sejarah museum &mdash; juga judul, bahan, dan asal benda
                pameran, kategori koleksi, fasilitas, keterangan foto, serta bab.
                Salah ketik ringan seperti &ldquo;ach&rdquo; untuk Aceh tetap
                ditemukan.
            </p>

            @include('partials.search-box', ['q' => $q ?? '', 'action' => '/cari'])

            @if ($q === null && $saran !== [])
                <div class="cari-saran">
                    <p class="cari-saran-judul">Coba kata kunci</p>
                    <ul>
                        @foreach ($saran as $s)
                            <li><a href="/cari?q={{ urlencode($s) }}">{{ $s }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($q !== null && $jumlah !== null)
                <p class="catalog-result">
                    Hasil untuk <strong>&ldquo;{{ $q }}&rdquo;</strong> · {{ $jumlah }} museum
                </p>
            @endif
        </section>

        <form class="catalog-filter" method="GET" action="/cari" role="group" aria-label="Filter pencarian">
            @if ($q !== null)
                <input type="hidden" name="q" value="{{ $q }}">
            @endif

            <div class="catalog-filter-field">
                <label for="cari-province">Provinsi</label>
                <select id="cari-province" name="province">
                    <option value="">Semua provinsi</option>
                    @foreach ($pilihan['provinsi'] as $p)
                        <option value="{{ $p }}" @selected($filter['province'] === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="cari-theme">Tema</label>
                <select id="cari-theme" name="theme">
                    <option value="">Semua tema</option>
                    @foreach ($pilihan['tema'] as $t)
                        <option value="{{ $t }}" @selected($filter['theme'] === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="cari-era">Era</label>
                <select id="cari-era" name="era">
                    <option value="">Semua era</option>
                    @foreach ($pilihan['era'] as $e)
                        <option value="{{ $e }}" @selected($filter['era'] === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="cari-chapter">Bab</label>
                <select id="cari-chapter" name="chapter">
                    <option value="">Semua bab</option>
                    @foreach ($definitions as $index => $bab)
                        <option value="{{ $index }}" @selected($filter['chapter'] === $index)>
                            {{ $roman[$index] }} · {{ $bab['judul'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="cari-minYear">Berdiri sejak</label>
                <input type="number" id="cari-minYear" name="minYear" min="1000" max="2100"
                       step="1" placeholder="mis. 1900" value="{{ $filter['minYear'] }}">
            </div>

            <div class="catalog-filter-actions">
                <button type="submit">Terapkan</button>
                @if ($adaFilter)
                    <a href="/cari{{ $q !== null ? '?q=' . urlencode($q) : '' }}">Bersihkan</a>
                @endif
            </div>
        </form>

        @if ($offline)
            <p class="data-warning">
                Basis data museum sedang tidak dapat dihubungi, jadi pencarian belum
                dapat dijalankan. Coba lagi setelah basis data tersedia.
            </p>
        @elseif ($museum === [])
            <div class="catalog-empty">
                <h2>Tidak ada museum yang cocok</h2>
                <p>
                    Tidak ada museum di graf yang memenuhi pencarian ini. Coba kata lain,
                    atau <a href="/katalog">lihat seluruh katalog</a>.
                </p>

                @if ($saran !== [])
                    <p class="cari-saran-judul">Mungkin maksud Anda</p>
                    <ul class="cari-saran-daftar">
                        @foreach (array_slice($saran, 0, 8) as $s)
                            <li><a href="/cari?q={{ urlencode($s) }}">{{ $s }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @else
            <div class="section-head">
                <div>
                    <h2>Hasil</h2>
                    <p class="section-sub">{{ $jumlah }} museum, diurutkan menurut nama.</p>
                </div>
            </div>

            @foreach ($museum as $m)
                <a class="museum" href="/museum/{{ $m['slug'] }}">
                    <div class="museum-photo">
                        <img src="{{ $m['foto'] !== '' ? $m['foto'] : '/images/placeholder-museum.svg' }}"
                             alt="Foto {{ $m['nama'] }}"
                             loading="lazy">
                    </div>
                    <div class="museum-body">
                        <p class="museum-place">
                            {!! SearchController::sorot(
                                collect([$m['kota'], $m['provinsi']])->filter()->join(' · ') ?: 'Lokasi tidak tercatat',
                                $q
                            ) !!}
                        </p>
                        <h3 class="museum-title">{!! SearchController::sorot($m['nama'], $q) !!}</h3>

                        @if ($m['tema'] !== [])
                            <p class="museum-themes">
                                {!! SearchController::sorot(collect($m['tema'])->take(3)->join(' · '), $q) !!}
                            </p>
                        @endif

                        <p class="catalog-meta">
                            @if ($m['era'] !== '')
                                <span>{{ $m['era'] }}</span>
                            @endif
                            @if ($m['tahun'] !== null)
                                <span>Berdiri {{ $m['tahun'] }}</span>
                            @endif
                        </p>

                        @if (! empty($alasan[$m['slug']]))
                            <p class="cari-alasan">
                                @foreach ($alasan[$m['slug']] as $i => $a)
                                    @if ($i > 0)
                                        <span class="cari-alasan-pisah">&middot;</span>
                                    @endif
                                    cocok pada <strong>{{ $a['jenis'] }}</strong>:
                                    {!! SearchController::sorot($a['teks'], $q) !!}
                                @endforeach
                            </p>
                        @endif
                    </div>
                </a>
            @endforeach
        @endif
    </div>
@endsection
