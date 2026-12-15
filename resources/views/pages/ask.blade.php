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
                @if (($hasil['tautan'] ?? []) !== [])
                    <p class="tanya-petunjuk">Nama museum yang bergaris bawah bisa diklik untuk membuka halaman detailnya.</p>
                @endif
            </section>
        </div>
    @endif

    <section class="tanya-mampu">
        <h2>Yang bisa ditanyakan</h2>
        <p class="tanya-mampu-sub">
            Halaman ini mengenali enam bentuk pertanyaan. Di luar itu, sistem menjawab jujur
            bahwa pertanyaannya belum dikenali daripada menebak.
        </p>
        <ul class="tanya-mampu-daftar">
            @foreach ($mampu as $m)
                <li>
                    <a href="{{ route('ask.index', ['q' => $m['contoh']]) }}">
                        <span class="tanya-mampu-pola">{{ $m['pola'] }}</span>
                        <span class="tanya-mampu-contoh">{{ $m['contoh'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endsection