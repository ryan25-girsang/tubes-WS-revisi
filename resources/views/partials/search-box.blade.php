@php($q = $q ?? '')

<form method="GET" action="/katalog" class="search-box" role="search">
    <label for="q" class="sr-only">Cari museum</label>
    <input type="search" id="q" name="q" value="{{ $q }}"
           placeholder="Cari nama museum, kota, atau tema">
    <button type="submit">Cari</button>
</form>
