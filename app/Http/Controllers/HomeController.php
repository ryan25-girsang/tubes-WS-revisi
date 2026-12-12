<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\ChapterQueries;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;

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
        } catch (FusekiException) {
            $counts = null;
            $hero = [];
            $featured = [];
            $totals = null;
        }

        return view('pages.home', [
            'counts' => $counts,
            'hero' => $hero,
            'featured' => $featured,
            'totals' => $totals,
            'definitions' => ChapterQueries::DEFINITIONS,
            'roman' => ChapterQueries::ROMAN,
        ]);
    }
}
