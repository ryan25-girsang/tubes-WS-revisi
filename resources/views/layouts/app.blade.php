<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Museum Sumatera')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="site-header">
        <nav class="wrap">
            <a href="/" @if (request()->routeIs('home*')) class="aktif" @endif>Beranda</a>
            <a href="/katalog" @if (request()->routeIs('catalog*')) class="aktif" @endif>Katalog</a>
            <a href="/tanya" @if (request()->routeIs('ask*')) class="aktif" @endif>Tanya</a>
            <a href="/peta" @if (request()->routeIs('map*')) class="aktif" @endif>Peta</a>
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
