<?php

namespace App\Http\Controllers;

use App\Semantic\FakeSparqlRunner;
use App\Semantic\Nl2Sparql;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AskController extends Controller
{
    public function index(Request $request): View
    {
        $pertanyaan = trim((string) $request->query('q', ''));
        $hasil = null;

        if ($pertanyaan !== '') {
            $nl2sparql = new Nl2Sparql();
            $runner = new FakeSparqlRunner();
            $hasil = $nl2sparql->jawab($pertanyaan, fn (string $q): array => $runner->run($q));
        }

        return view('pages.ask', [
            'pertanyaan' => $pertanyaan,
            'hasil' => $hasil,
            'contoh' => $this->contohPertanyaan(),
        ]);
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
