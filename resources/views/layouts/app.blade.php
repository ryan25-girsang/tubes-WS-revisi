<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Museum Sumatera')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    {{--
        Navbar: merek + navigasi utama dalam satu kapsul mengambang.
        Disunting Ryan F (lihat riwayat commit) atas izin grup; sebelumnya
        berisi empat tautan polos tanpa merek dan tanpa penanda halaman aktif.
        Jangan menambah tautan baru di sini tanpa memberi tahu grup.
    --}}
    <header class="site-header">
        <nav class="site-nav" aria-label="Navigasi utama">
            <a class="site-brand" href="/" @if (request()->routeIs('home')) aria-current="page" @endif>
                <span class="site-brand-mark" aria-hidden="true">MS</span>
                <span class="site-brand-name">Museum Sumatera</span>
            </a>

            <div class="site-links">
                <a href="/" @if (request()->routeIs('home')) class="is-active" aria-current="page" @endif>Beranda</a>
                <a href="/katalog" @if (request()->is('katalog*')) class="is-active" aria-current="page" @endif>Katalog</a>
                <a href="/tanya" @if (request()->is('tanya*')) class="is-active" aria-current="page" @endif>Tanya</a>
                <a href="/peta" @if (request()->is('peta*')) class="is-active" aria-current="page" @endif>Peta</a>
            </div>

            <a class="site-cta" href="/katalog">Jelajahi</a>
        </nav>
    </header>
    <main class="wrap">
        @yield('content')
    </main>
    <footer class="wrap">
        <p>Data museum belum seluruhnya terverifikasi.</p>
    </footer>
</body>
</html>
