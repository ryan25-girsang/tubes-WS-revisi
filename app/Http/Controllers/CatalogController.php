<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\CatalogQueries;
use App\Semantic\Queries\ChapterQueries;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(private CatalogQueries $queries) {}

    public function index(Request $request): View
    {
        $q = $this->teks($request->query('q'));

        $filter = [
            'q' => $q,
            'province' => $this->teks($request->query('province')),
            'theme' => $this->teks($request->query('theme')),
            'era' => $this->teks($request->query('era')),
            'minYear' => $this->angka($request->query('minYear')),
            'chapter' => $this->angka($request->query('chapter')),
        ];

        $museum = null;
        $pilihan = ['provinsi' => [], 'tema' => [], 'era' => []];
        $judulBab = null;
        $offline = false;

        try {
            $museum = $this->queries->catalog($filter);

            // Pilihan filter dan judul bab hanya pelengkap: kalau query itu gagal,
            // daftar museum yang sudah didapat tetap ditampilkan.
            try {
                $pilihan = $this->queries->pilihanFilter();
                $judulBab = $filter['chapter'] !== null
                    ? $this->queries->judulBab($filter['chapter'])
                    : null;
            } catch (FusekiException) {
                $pilihan = ['provinsi' => [], 'tema' => [], 'era' => []];
                $judulBab = null;
            }
        } catch (FusekiException) {
            // Katalog tetap bisa dibuka: halaman memberi tahu basis data sedang
            // tidak terjangkau, bukan menampilkan halaman galat 500.
            $offline = true;
        }

        return view('pages.catalog', [
            'museum' => $museum,
            'offline' => $offline,
            'q' => $q,
            'filter' => $filter,
            'pilihan' => $pilihan,
            'judulBab' => $judulBab,
            'definitions' => ChapterQueries::DEFINITIONS,
            'roman' => ChapterQueries::ROMAN,
        ]);
    }

    private function teks(mixed $nilai): ?string
    {
        if (! is_scalar($nilai)) {
            return null;
        }

        $nilai = trim((string) $nilai);

        return $nilai === '' ? null : $nilai;
    }

    private function angka(mixed $nilai): ?int
    {
        if (! is_scalar($nilai)) {
            return null;
        }

        $nilai = trim((string) $nilai);

        return ctype_digit($nilai) ? (int) $nilai : null;
    }
}
