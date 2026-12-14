<?php

namespace App\Http\Controllers;

use App\Semantic\Nl2Sparql;
use App\Services\FusekiClient;
use App\Services\FusekiException;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AskController extends Controller
{
    public function __construct(private FusekiClient $fuseki) {}

    public function index(Request $request): View
    {
        $pertanyaan = trim((string) $request->query('q', ''));
        $hasil = null;

        if ($pertanyaan !== '') {
            $nl2sparql = new Nl2Sparql();

            try {
                $hasil = $nl2sparql->jawab(
                    $pertanyaan,
                    fn(string $query): array => $this->fuseki->query($query),
                );
            } catch (FusekiException) {
                $hasil = $this->hasilOffline($pertanyaan);
            }
        }

        return view('pages.ask', [
            'pertanyaan' => $pertanyaan,
            'hasil' => $hasil,
            'contoh' => $this->contohPertanyaan(),
        ]);
    }

    private function hasilOffline(string $pertanyaan): array
    {
        return [
            'pertanyaan' => $pertanyaan,
            'pola' => null,
            'polaLabel' => null,
            'query' => '',
            'lolos' => false,
            'pesan' => 'fuseki tidak dapat dihubungi',
            'jawaban' => 'Basis data museum tidak dapat dihubungi, jadi pertanyaan ini belum bisa dijawab. '
                . 'Coba lagi setelah Fuseki menyala.',
            'sumber' => [],
            'baris' => [],
            'kolom' => [],
            'tautan' => [],
        ];
    }

    private function contohPertanyaan(): array
    {
        return [
            'museum di Aceh',
            'museum tema etnografi',
            'jumlah museum per provinsi',
            'provinsi dengan museum terbanyak',
            'kapan Museum Negeri Aceh berdiri',
            'museum yang terkait dengan Museum Negeri Jambi',
        ];
    }
}