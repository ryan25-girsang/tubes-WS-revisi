<?php

namespace App\Http\Controllers;

use App\Semantic\Queries\MapQueries;
use App\Services\FusekiClient;
use App\Services\FusekiException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MapController extends Controller
{
    public function index(Request $request, FusekiClient $fuseki): View
    {
        $points = [];
        $provinsi = [];
        $dipilih = null;
        $error = null;

        try {
            $provinsi = MapQueries::provinces($fuseki);

            // Parameter hanya dipakai bila benar-benar ada di data. Nilai asing
            // (mis. diketik manual di URL) diabaikan, bukan menghasilkan peta kosong
            // yang membingungkan.
            $diminta = trim((string) $request->query('provinsi', ''));
            foreach ($provinsi as $nama) {
                if (mb_strtolower($nama, 'UTF-8') === mb_strtolower($diminta, 'UTF-8')) {
                    $dipilih = $nama;
                    break;
                }
            }

            $points = MapQueries::points($fuseki, $dipilih);
        } catch (FusekiException) {
            // Beda antara "tidak ada data" dan "Fuseki mati". Pesan pengecualian memuat
            // alamat endpoint, jadi pengunjung hanya diberi kalimat umum.
            $error = 'Basis data museum sedang tidak dapat dihubungi. Pastikan Fuseki sudah menyala.';
        }

        return view('pages.map', [
            'points' => $points,
            'provinsi' => $provinsi,
            'dipilih' => $dipilih,
            'error' => $error,
        ]);
    }
}
