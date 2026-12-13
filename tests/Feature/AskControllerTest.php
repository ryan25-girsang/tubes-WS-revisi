<?php

namespace Tests\Feature;

use App\Semantic\Nl2Sparql;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AskControllerTest extends TestCase
{
    private function jawabanFuseki(array $vars, array $bindings): array
    {
        return [
            'head' => ['vars' => $vars],
            'results' => ['bindings' => $bindings],
        ];
    }

    #[Test]
    public function halaman_tanya_tampil_tanpa_pertanyaan(): void
    {
        Http::preventStrayRequests();

        $response = $this->get('/tanya');

        $response->assertOk();
        $response->assertSee('Bertanya kepada arsip, bukan menebak', false);
        $response->assertSee('museum di Aceh', false);
    }

    #[Test]
    public function pertanyaan_dijawab_dari_hasil_fuseki(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/museum/query' => Http::sequence()
                ->push($this->jawabanFuseki(
                    ['iri', 'label'],
                    [
                        ['iri' => ['type' => 'uri', 'value' => Nl2Sparql::RES.'province/aceh'], 'label' => ['type' => 'literal', 'value' => 'Aceh']],
                    ],
                ))
                ->push($this->jawabanFuseki(
                    ['museum', 'nama', 'kota', 'provinsi'],
                    [
                        ['museum' => ['type' => 'uri', 'value' => Nl2Sparql::RES.'museum/museum-negeri-aceh'], 'nama' => ['type' => 'literal', 'value' => 'Museum Negeri Aceh'], 'kota' => ['type' => 'literal', 'value' => 'Banda Aceh'], 'provinsi' => ['type' => 'literal', 'value' => 'Aceh']],
                    ],
                )),
        ]);

        $response = $this->get('/tanya?q='.urlencode('museum di Aceh'));

        $response->assertOk();
        $response->assertSee('Ditemukan 1 museum di provinsi Aceh: Museum Negeri Aceh.', false);
        $response->assertSee(Nl2Sparql::RES.'museum/museum-negeri-aceh', false);
        $response->assertSee('Guard: lolos', false);
    }

    #[Test]
    public function fuseki_mati_dijawab_jujur_bukan_error_500(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/museum/query' => fn () => throw new ConnectionException('connection refused'),
        ]);

        $response = $this->get('/tanya?q='.urlencode('museum di Aceh'));

        $response->assertOk();
        $response->assertSee('Basis data museum tidak dapat dihubungi', false);
    }

    #[Test]
    public function pertanyaan_belum_dikenali_tidak_menyentuh_fuseki(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->get('/tanya?q='.urlencode('siapa presiden pertama Indonesia'));

        $response->assertOk();
        $response->assertSee('Bentuk pertanyaan ini belum dikenali.', false);
        Http::assertNothingSent();
    }

    #[Test]
    public function pertanyaan_kosong_tidak_menyentuh_fuseki(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->get('/tanya?q='.urlencode('   '));

        $response->assertOk();
        Http::assertNothingSent();
    }

    #[Test]
    public function hasil_kosong_dari_fuseki_dijawab_tidak_ditemukan(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/museum/query' => Http::response($this->jawabanFuseki(['iri', 'label'], []), 200),
        ]);

        $response = $this->get('/tanya?q='.urlencode('museum di AntahBerantah'));

        $response->assertOk();
        $response->assertSee('Tidak ditemukan di graf.', false);
    }
}
