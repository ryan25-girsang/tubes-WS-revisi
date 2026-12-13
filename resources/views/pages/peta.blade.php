@extends('layouts.app')

@php
    $jumlah = count($titik);

    $aktif = [];
    if ($filter['province'] !== null) {
        $aktif[] = 'provinsi ' . $filter['province'];
    }
    if ($filter['chapter'] !== null) {
        $aktif[] = 'bab ' . $filter['chapter'] . (isset($definitions[$filter['chapter']]) ? ' — ' . $definitions[$filter['chapter']]['judul'] : '');
    }
@endphp

@section('title', 'Peta — Museum Sumatera')

@section('content')
    <div class="bento">
        <section class="catalog-head">
            <p class="catalog-eyebrow">Peta</p>
            <h1>Sebaran museum, dari Sabang sampai Lampung</h1>
            <p class="catalog-lede">
                Setiap titik diletakkan dari koordinat yang tersimpan di graf, bukan
                digambar tangan. Klik satu titik untuk membuka halaman museumnya, atau
                pakai daftar di samping peta.
            </p>
        </section>

        <form class="catalog-filter" method="GET" action="/peta" role="group" aria-label="Filter peta">
            <div class="catalog-filter-field">
                <label for="peta-province">Provinsi</label>
                <select id="peta-province" name="province">
                    <option value="">Semua provinsi</option>
                    @foreach ($pilihan['provinsi'] as $p)
                        <option value="{{ $p }}" @selected($filter['province'] === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-field">
                <label for="peta-chapter">Bab</label>
                <select id="peta-chapter" name="chapter">
                    <option value="">Semua bab</option>
                    @foreach ($definitions as $index => $bab)
                        <option value="{{ $index }}" @selected($filter['chapter'] === $index)>
                            {{ $roman[$index] }} · {{ $bab['judul'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="catalog-filter-actions">
                <button type="submit">Terapkan</button>
                @if ($aktif !== [])
                    <a href="/peta">Bersihkan</a>
                @endif
            </div>
        </form>

        @if ($offline)
            <p class="data-warning">
                Basis data museum sedang tidak dapat dihubungi, jadi peta belum dapat
                digambar. Coba muat ulang setelah basis data tersedia.
            </p>
        @else
            <div class="peta-bungkus">
                <div class="peta-kanvas">
                    @include('partials.peta-svg', ['titik' => $titik])
                </div>

                {{-- Daftar ini bukan hiasan: peta SVG sulit dipakai pembaca layar,
                     jadi daftar adalah jalan masuk yang setara. --}}
                <aside class="peta-daftar" aria-label="Daftar museum di peta">
                    <p class="peta-daftar-judul">
                        {{ $jumlah }} museum{{ $aktif !== [] ? ' · ' . implode(', ', $aktif) : '' }}
                    </p>

                    @if ($jumlah === 0)
                        <p class="section-sub">
                            Tidak ada museum berkoordinat yang cocok dengan filter ini.
                            <a class="section-link" href="/peta">Bersihkan filter</a>.
                        </p>
                    @else
                        <ul>
                            @foreach ($titik as $t)
                                <li>
                                    <a href="/museum/{{ $t['slug'] }}">
                                        <span class="peta-daftar-nama">{{ $t['nama'] }}</span>
                                        <span class="peta-daftar-lokasi">
                                            {{ collect([$t['kota'], $t['provinsi']])->filter()->join(' · ') ?: 'Lokasi tidak tercatat' }}
                                        </span>
                                        <span class="peta-daftar-koordinat">
                                            {{ number_format($t['lat'], 3) }}, {{ number_format($t['lon'], 3) }}
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </aside>
            </div>
        @endif
    </div>
@endsection
