<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\MuseumQueries;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

class MuseumController extends Controller
{
    public function __construct(private MuseumQueries $queries)
    {
    }

    public function show(string $slug): View
    {
        try {
            $museum = $this->queries->museum($slug);
        } catch (FusekiException) {
            return view('pages.museum', [
                'museum' => null,
                'offline' => true,
                'slug' => $slug,
            ]);
        }

        // Fuseki menjawab dengan nol baris untuk museum yang tidak ada, jadi
        // null di sini berarti benar-benar tidak ditemukan — bukan Fuseki mati.
        if ($museum === null) {
            abort(404);
        }

        try {
            $exhibits = $this->queries->exhibits($slug);
            $gallery = $this->queries->gallery($slug);
            $sources = $this->queries->sources($slug);

            // Benang merah bersifat pelengkap: kegagalan query CONSTRUCT tidak
            // boleh menjatuhkan seluruh halaman.
            try {
                $related = $this->queries->related($slug);
            } catch (FusekiException) {
                $related = [];
            }
        } catch (FusekiException) {
            return view('pages.museum', [
                'museum' => null,
                'offline' => true,
                'slug' => $slug,
            ]);
        }

        return view('pages.museum', [
            'museum' => $museum,
            'exhibits' => $exhibits,
            'gallery' => $gallery,
            'sources' => $sources,
            'related' => $related,
            'queries' => [
                'museum' => $this->queries->museumQuery($slug),
                'pameran' => $this->queries->exhibitsQuery($slug),
                'galeri' => $this->queries->galleryQuery($slug),
                'sumber' => $this->queries->sourcesQuery($slug),
                'benangMerah' => $this->queries->relatedQuery($slug),
            ],
            'offline' => false,
        ]);
    }

    /**
     * Unduh Turtle satu museum lewat DESCRIBE (materi P6).
     *
     * Tidak memakai `FusekiClient::query()` karena DESCRIBE menghasilkan
     * `text/turtle`, bukan `application/sparql-results+json`.
     */
    public function turtle(string $slug): Response
    {
        $iri = 'https://museumsumatera.id/resource/'.preg_replace('/[^a-z0-9-]/', '', strtolower($slug));

        try {
            $response = Http::asForm()
                ->withHeaders(['Accept' => 'text/turtle'])
                ->timeout((int) config('museum.fuseki.timeout', 30))
                ->post((string) config('museum.fuseki.query'), ['query' => 'DESCRIBE <'.$iri.'>']);
        } catch (ConnectionException) {
            abort(503, 'Basis data museum tidak dapat dihubungi.');
        }

        if (! $response->successful()) {
            abort(503, 'Basis data museum tidak dapat dihubungi.');
        }

        $turtle = $response->body();

        // DESCRIBE untuk subjek yang tidak ada hanya mengembalikan baris PREFIX.
        $isi = preg_replace('/^\s*(@?PREFIX\b.*|@prefix\b.*)$/mi', '', $turtle) ?? '';
        if (trim($isi) === '') {
            abort(404);
        }

        return response($turtle, 200, [
            'Content-Type' => 'text/turtle; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$slug.'.ttl"',
        ]);
    }
}
