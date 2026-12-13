<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\MapQueries;
use App\Services\FusekiClient;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;

class MapController extends Controller
{
    public function index(FusekiClient $fuseki): View
    {
        $points = [];
        $error = null;

        try {
            $points = MapQueries::points($fuseki);
        } catch (FusekiException) {
            // Beda antara "tidak ada data" dan "Fuseki mati". Pesan pengecualian memuat
            // alamat endpoint, jadi pengunjung hanya diberi kalimat umum.
            $error = 'Basis data museum sedang tidak dapat dihubungi. Pastikan Fuseki sudah menyala.';
        }

        return view('pages.map', [
            'points' => $points,
            'error' => $error,
            'query' => MapQueries::query(),
        ]);
    }
}
