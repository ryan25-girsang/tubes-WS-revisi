@extends('layouts.app')

@php
    $jumlah = $museum === null ? null : count($museum);

    // Keterangan hasil: hanya filter yang benar-benar dipakai yang disebut.
    $aktif = [];
    if ($filter['province'] !== null) {
        $aktif[] = 'provinsi ' . $filter['province'];
    }
    if ($filter['theme'] !== null) {
        $aktif[] = 'tema ' . $filter['theme'];
    }
    if ($filter['era'] !== null) {
        $aktif[] = 'era ' . $filter['era'];
    }
    if ($filter['minYear'] !== null) {
        $aktif[] = 'berdiri sejak ' . $filter['minYear'];
    }
    if ($filter['chapter'] !== null) {
        $aktif[] = 'bab ' . $filter['chapter'] . ($judulBab ? ' — ' . $judulBab : '');
    }
@endphp

@section('title', 'Katalog — Museum Sumatera')

@section('content')
    <div class="bento">
        <section class="catalog-head">
            <p class="catalog-eyebrow">Katalog</p>
            <h1>Seluruh museum, satu halaman</h1>
            <p class="catalog-lede">
                Daftar ini dibaca langsung dari graf RDF. Setiap kartu adalah satu museum
                yang lolos filter, bukan salinan data yang disimpan di aplikasi.
            </p>

            {{-- Kotak pencarian milik Ryan F. Hasilnya tampil di halaman ini juga,
                 jadi form mengarah ke /katalog. `q` kosong otomatis jadi string kosong. --}}
            @include('partials.search-box', ['q' => $q ?? '', 'action' => '/katalog'])

            @if ($filter['q'] !== null)
                <p class="catalog-result">
                    Hasil untuk <strong>&ldquo;{{ $filter['q'] }}&rdquo;</strong>
                    @if ($jumlah !== null)
                        · {{ $jumlah }} museum
                    @endif
                </p>
            @endif
        </section>

        {{-- Filter: form GET biasa, tanpa JavaScript. Nilai pilihannya dari graf. --}}
        <form class="catalog-filter" method="GET" action="/katalog" role="group" aria-label="Filter katalog">
            @if ($filter['q'] !== null)
                <input type="hidden" name="q" value="{{ $filter['q'] }}">
            @endif

            <div class="catalog-filter-field">
                <label for="filter-province">Provinsi</label>
                <select id="filter-province" name="province">
                    <option value="">Semua provinsi</option>
                    @foreach ($pilihan['provinsi'] as $p)
                        <option value="{{ $p }}" @selected($filter['province'] === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="filter-theme">Tema</label>
                <select id="filter-theme" name="theme">
                    <option value="">Semua tema</option>
                    @foreach ($pilihan['tema'] as $t)
                        <option value="{{ $t }}" @selected($filter['theme'] === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="filter-era">Era</label>
                <select id="filter-era" name="era">
                    <option value="">Semua era</option>
                    @foreach ($pilihan['era'] as $e)
                        <option value="{{ $e }}" @selected($filter['era'] === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="filter-chapter">Bab</label>
                <select id="filter-chapter" name="chapter">
                    <option value="">Semua bab</option>
                    @foreach ($definitions as $index => $bab)
                        <option value="{{ $index }}" @selected($filter['chapter'] === $index)>
                            {{ $roman[$index] }} · {{ $bab['judul'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="filter-minYear">Berdiri sejak</label>
                <input type="number" id="filter-minYear" name="minYear" min="1000" max="2100"
                       step="1" placeholder="mis. 1900" value="{{ $filter['minYear'] }}">
            </div>

            <div class="catalog-filter-actions">
                <button type="submit">Terapkan</button>
                @if ($aktif !== [] || $filter['q'] !== null)
                    <a href="/katalog">Bersihkan</a>
                @endif
            </div>
        </form>

        @if ($aktif !== [])
            <p class="catalog-active">
                Filter aktif: {{ implode(' · ', $aktif) }}.
            </p>
        @endif

        @if ($offline)
            <p class="data-warning">
                Basis data museum sedang tidak dapat dihubungi, jadi daftar museum belum
                dapat dimuat. Filter di atas tetap bisa dipakai setelah basis data hidup.
            </p>
        @elseif ($museum === [])
            <div class="catalog-empty">
                <h2>Tidak ada museum yang cocok</h2>
                <p>
                    Tidak ada museum di graf yang memenuhi filter ini.
                    @if ($filter['q'] !== null)
                        Coba kata kunci lain, atau
                    @endif
                    <a href="/katalog">kembali ke seluruh katalog</a>.
                </p>
            </div>
        @else
            <div class="section-head">
                <div>
                    <h2>Daftar museum</h2>
                    <p class="section-sub">
                        {{ $jumlah }} museum, diurutkan menurut nama.
                    </p>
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
                            {{ collect([$m['kota'], $m['provinsi']])->filter()->join(' · ') ?: 'Lokasi tidak tercatat' }}
                        </p>
                        <h3 class="museum-title">{{ $m['nama'] }}</h3>

                        @if ($m['tema'] !== [])
                            <p class="museum-themes">{{ collect($m['tema'])->take(3)->join(' · ') }}</p>
                        @endif

                        <p class="catalog-meta">
                            @if ($m['era'] !== '')
                                <span>{{ $m['era'] }}</span>
                            @endif
                            @if ($m['tahun'] !== null)
                                <span>Berdiri {{ $m['tahun'] }}</span>
                            @endif
                        </p>
                    </div>
                </a>
            @endforeach
        @endif
    </div>
@endsection
