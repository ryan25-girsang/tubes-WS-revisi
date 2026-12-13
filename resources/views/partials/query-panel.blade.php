@php($catatan = $catatan ?? null)

<details class="query-panel">
    <summary>Lihat query SPARQL halaman ini</summary>
    <pre>{{ $query }}</pre>
    @if ($catatan)
        <p class="query-note">{{ $catatan }}</p>
    @endif
</details>
