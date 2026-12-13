@php
    $titik = $titik ?? [];
    $sorot = $sorot ?? null;
    $kecil = $kecil ?? false;

    // Proyeksi dipakai lewat PetaQueries supaya kotak batas hanya didefinisikan
    // di satu tempat (config/museum.php); partial tidak menghitung sendiri.
    $peta = app(\App\Semantic\Queries\PetaQueries::class);

    [$vbX, $vbY, $vbW, $vbH] = (array) config('museum.peta.viewbox', [0, 0, 600, 720]);

    $posisi = [];
    foreach ($titik as $t) {
        $p = $peta->proyeksi((float) $t['lat'], (float) $t['lon']);
        $posisi[] = ['data' => $t, 'x' => $p['x'], 'y' => $p['y']];
    }
@endphp

{{--
    Siluet Sumatera digambar dengan tangan dari koordinat proyeksi yang sama
    dengan titik museum, jadi posisi relatif titik terhadap daratan konsisten.
    Bentuknya kasar: cukup dikenali sebagai Sumatera (langsing, miring dari
    barat laut ke tenggara), bukan peta kartografi.
--}}
<svg class="peta-svg {{ $kecil ? 'is-kecil' : '' }}"
     viewBox="{{ $vbX }} {{ $vbY }} {{ $vbW }} {{ $vbH }}"
     role="img"
     aria-label="Peta sebaran museum di Pulau Sumatera, {{ count($posisi) }} museum">

    <g class="peta-darat" aria-hidden="true">
        {{-- Daratan utama: Aceh (barat laut) sampai Lampung (tenggara). --}}
        <path d="M 30 22
                 L 62 14 L 92 22 L 110 40 L 118 62 L 134 76
                 L 152 86 L 170 104 L 186 126 L 206 142
                 L 224 162 L 244 176 L 262 196 L 284 214
                 L 302 238 L 322 258 L 342 282 L 362 308
                 L 384 332 L 404 360 L 424 388 L 444 418
                 L 464 448 L 484 480 L 502 514 L 518 548
                 L 532 582 L 544 616 L 552 650 L 556 682
                 L 540 690 L 522 668 L 506 636 L 488 602
                 L 470 570 L 450 538 L 432 508 L 412 478
                 L 392 450 L 372 422 L 352 396 L 332 370
                 L 312 346 L 292 322 L 272 300 L 252 278
                 L 232 258 L 212 238 L 192 218 L 172 198
                 L 152 178 L 132 158 L 114 136 L 98 112
                 L 84 86 L 70 58 L 52 40 Z" />

        {{-- Pulau Simeulue, di lepas pantai barat Aceh. --}}
        <ellipse cx="58" cy="120" rx="11" ry="20" />

        {{-- Kepulauan Nias. --}}
        <ellipse cx="182" cy="270" rx="12" ry="22" />

        {{-- Kepulauan Batu dan Siberut (Mentawai). --}}
        <ellipse cx="196" cy="350" rx="10" ry="18" />
        <ellipse cx="212" cy="404" rx="11" ry="26" />

        {{-- Kepulauan Riau: Bintan dan Batam. --}}
        <ellipse cx="514" cy="308" rx="10" ry="9" />
        <ellipse cx="528" cy="330" rx="7" ry="7" />

        {{-- Bangka dan Belitung. --}}
        <ellipse cx="556" cy="466" rx="15" ry="24" />
        <ellipse cx="584" cy="512" rx="11" ry="14" />

        {{-- Kepulauan Seribu di ujung selatan Lampung (kecil). --}}
        <ellipse cx="566" cy="684" rx="8" ry="6" />
    </g>

    @foreach ($posisi as $p)
        @php($t = $p['data'])
        @php($iniSorot = $sorot !== null && $sorot === $t['slug'])
        <a class="peta-titik {{ $iniSorot ? 'is-sorot' : '' }}"
           href="/museum/{{ $t['slug'] }}"
           data-provinsi="{{ $t['provinsi'] }}"
           data-bab="{{ $t['bab'] }}">
            <title>{{ $t['nama'] }}{{ $t['kota'] !== '' ? ' — ' . $t['kota'] : '' }}</title>
            <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="{{ $iniSorot ? 9 : 5.5 }}" />
            @unless ($kecil)
                <text x="{{ $p['x'] + 11 }}" y="{{ $p['y'] + 4 }}">{{ $t['nama'] }}</text>
            @endunless
        </a>
    @endforeach
</svg>
