@extends('layouts.app')

@section('title', 'Tanya — Museum Sumatera')

@section('content')
    <section class="tanya-pembuka">
        <p class="label">Tanya jawab berbasis graf</p>
        <h1>Bertanya kepada arsip, bukan menebak</h1>
        <p class="lede">
            Pertanyaan Anda diterjemahkan menjadi kueri SPARQL, diperiksa lebih dulu, lalu
            dijalankan pada graf museum. Jawaban hanya disusun dari data yang benar-benar keluar
            dari kueri itu — bila graf tidak memuat jawabannya, sistem berkata tidak ditemukan,
            bukan mengarang.
        </p>
    </section>

    <hr class="rule">

    <form class="tanya-form" method="GET" action="{{ route('ask.index') }}">
        <label for="q" class="label">Pertanyaan</label>
        <div class="tanya-form-baris">
            <input id="q" type="text" name="q" value="{{ $pertanyaan }}"
                placeholder="Misalnya: museum apa saja yang ada di Aceh?" maxlength="300" autocomplete="off">
            <button type="submit">Tanya</button>
        </div>
    </form>

    <div class="tanya-contoh">
        <p class="label">Contoh pertanyaan</p>
        <ul>
            @foreach ($contoh as $c)
                <li>
                    <a href="{{ route('ask.index', ['q' => $c]) }}">{{ $c }}</a>
                </li>
            @endforeach
        </ul>
    </div>

    @if ($hasil !== null)
        <div class="tanya-hasil">
            <section>
                <p class="label">Jawaban</p>
                <div class="tanya-jawaban">{!! \App\Support\JawabanTautan::render($hasil['jawaban'], $hasil['tautan'] ?? []) !!}</div>
            </section>
        </div>
    @endif

    <section class="tanya-penjagaan">
        <h2>Bagaimana jawabannya dijaga</h2>
        <ol>
            <li>
                <strong>Skema dari graf.</strong> Hanya nama kelas dan properti yang ada di data
                yang boleh dipakai. Properti karangan ditolak.
            </li>
            <li>
                <strong>Guard sebelum eksekusi.</strong> Kueri wajib berbentuk
                <code>SELECT</code>, wajib memakai <code>LIMIT</code> kecil, dan hanya boleh
                menyebut IRI yang dikenal.
            </li>
            <li>
                <strong>Jawaban dari data.</strong> Hasil kosong dijawab &ldquo;tidak ditemukan di
                graf&rdquo; tanpa diserahkan ke model bahasa.
            </li>
            <li>
                <strong>Sumber ditempel kode.</strong> IRI sumber diambil dari hasil kueri, bukan
                dikarang.
            </li>
        </ol>
        <p class="tanya-catatan">
            Guard memeriksa bentuk kueri, bukan hak akses pengguna. Otorisasi dilakukan terpisah di
            server.
        </p>
    </section>
@endsection