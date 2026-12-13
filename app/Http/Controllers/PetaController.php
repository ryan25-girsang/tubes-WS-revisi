<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\CatalogQueries;
use App\Semantic\Queries\ChapterQueries;
use App\Semantic\Queries\PetaQueries;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PetaController extends Controller
{
    public function __construct(
        private PetaQueries $peta,
        private CatalogQueries $katalog,
    ) {}

    public function index(Request $request): View
    {
        $filter = [
            'province' => $this->teks($request->query('province')),
            'chapter' => $this->angka($request->query('chapter')),
        ];

        $titik = [];
        $pilihan = ['provinsi' => [], 'tema' => [], 'era' => []];
        $offline = false;

        try {
            $titik = $this->peta->titik($filter);

            // Daftar pilihan filter bersifat pelengkap: kalau query ini gagal,
            // peta tetap tampil dengan filter kosong alih-alih halaman galat.
            try {
                $pilihan = $this->katalog->pilihanFilter();
            } catch (FusekiException) {
                $pilihan = ['provinsi' => [], 'tema' => [], 'era' => []];
            }
        } catch (FusekiException) {
            $offline = true;
        }

        return view('pages.peta', [
            'titik' => $titik,
            'offline' => $offline,
            'filter' => $filter,
            'pilihan' => $pilihan,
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
