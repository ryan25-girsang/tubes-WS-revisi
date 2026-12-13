<?php

return [
    'paths' => [
        'museums' => base_path('data/museums.json'),
        'vocabularies' => base_path('data/vocabularies.json'),
        'ontology' => base_path('ontology/museum-sumatera.ttl'),
        'turtle' => base_path('data/museum-sumatera.ttl'),
    ],

    'fuseki' => [
        'query' => env('FUSEKI_QUERY_ENDPOINT', 'http://localhost:3030/museum/query'),
        'update' => env('FUSEKI_UPDATE_ENDPOINT', 'http://localhost:3030/museum/update'),
        'data' => env('FUSEKI_DATA_ENDPOINT', 'http://localhost:3030/museum/data'),
        'timeout' => (int) env('FUSEKI_TIMEOUT', 30),
    ],

    /*
     * Kotak batas siluet Sumatera di `partials/peta-svg.blade.php`, dipakai untuk
     * memetakan latitude/longitude museum ke koordinat SVG. Nilainya sengaja
     * sedikit lebih lebar daripada daratan supaya titik di tepi (Sabang, Krui)
     * tidak menempel di garis tepi gambar.
     */
    'peta' => [
        'bbox' => [
            'lat_min' => -6.2,
            'lat_max' => 6.2,
            'lon_min' => 94.5,
            'lon_max' => 106.5,
        ],
        'viewbox' => [0, 0, 600, 720],
    ],
];
