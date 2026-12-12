<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\ChapterQueries;
use Illuminate\Contracts\View\View;
use RuntimeException;

class HomeController extends Controller
{
    public function __construct(private ChapterQueries $chapters)
    {
    }

    public function index(): View
    {
        try {
            $counts = $this->chapters->chapters();
            $hero = $this->chapters->heroImages();
            $featured = $this->chapters->featured();
            $totals = $this->chapters->totals();

            // Bukti penalaran: diambil dari Fuseki, bukan ditulis `true` di view.
            // `museum-negeri-aceh` hanya bertipe sdp:StateMuseum di data; fakta
            // bahwa ia juga sdp:Museum adalah hasil reasoner rdfs:subClassOf.
            $askProof = $this->chapters->askProof();
        } catch (RuntimeException) {
            $counts = null;
            $hero = [];
            $featured = [];
            $totals = null;
            $askProof = null;
        }

        return view('pages.home', [
            'counts' => $counts,
            'hero' => $hero,
            'featured' => $featured,
            'totals' => $totals,
            'askProof' => $askProof,
            'askProofQuery' => $this->chapters->askProofQuery(),
            'definitions' => ChapterQueries::DEFINITIONS,
            'roman' => ChapterQueries::ROMAN,
        ]);
    }
}
