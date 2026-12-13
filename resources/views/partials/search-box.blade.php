@php
    $q = $q ?? '';
    // Halaman pemanggil boleh mengarahkan form ke dirinya sendiri. Default ke
    // /cari, karena di situlah hasil pencarian ditampilkan lengkap.
    $action = $action ?? '/cari';
@endphp

<form method="GET" action="{{ $action }}" class="search-box" role="search">
    <label for="q" class="sr-only">Cari museum</label>
    <input type="search" id="q" name="q" value="{{ $q }}"
           placeholder="Cari nama museum, kota, tema, atau isi deskripsi">
    <button type="submit">Cari</button>
</form>
