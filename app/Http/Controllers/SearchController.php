<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\CatalogQueries;
use App\Semantic\Queries\ChapterQueries;
use App\Semantic\Queries\SearchFilter;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SearchController extends Controller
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
        $saran = [];
        $alasan = [];
        $offline = false;

        try {
            $museum = $this->queries->catalog($filter);

            // Pilihan filter dan saran bersifat pelengkap: kegagalannya tidak boleh
            // menjatuhkan hasil pencarian yang sudah didapat.
            try {
                $pilihan = $this->queries->pilihanFilter();
                $saran = $this->queries->saran();
            } catch (FusekiException) {
                $pilihan = ['provinsi' => [], 'tema' => [], 'era' => []];
                $saran = [];
            }

            // Alasan cocok juga pelengkap. Bila query ini gagal, kartu hasil tetap
            // tampil tanpa keterangan "cocok pada ...".
            try {
                $alasan = $this->queries->petunjukCocok($museum, $q);
            } catch (FusekiException) {
                $alasan = [];
            }
        } catch (FusekiException) {
            $offline = true;
        }

        return view('pages.search', [
            'museum' => $museum,
            'offline' => $offline,
            'q' => $q,
            'filter' => $filter,
            'pilihan' => $pilihan,
            'saran' => $saran,
            'alasan' => $alasan,
            'definitions' => ChapterQueries::DEFINITIONS,
            'roman' => ChapterQueries::ROMAN,
        ]);
    }

    /**
     * Bungkus potongan teks yang cocok dengan `<mark>`.
     *
     * Hasilnya sudah di-escape lebih dulu, jadi aman dicetak dengan `{!! !!}`.
     * Kata kunci dibersihkan lewat `SearchFilter::bersihkan()` supaya hanya kata
     * yang benar-benar dipakai query yang disorot, dan tidak ada karakter regex
     * atau tanda kutip yang lolos ke pola.
     */
    public static function sorot(?string $teks, ?string $q): string
    {
        $teks = (string) $teks;
        $kata = SearchFilter::bersihkan($q);

        if ($kata === '') {
            return e($teks);
        }

        $aman = e($teks);
        $pola = '/('.preg_quote(e($kata), '/').')/iu';

        return preg_replace($pola, '<mark>$1</mark>', $aman) ?? $aman;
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
