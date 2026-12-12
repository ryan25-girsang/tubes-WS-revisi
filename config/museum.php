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
];
