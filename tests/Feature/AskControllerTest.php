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
                        ['iri' => ['type' => 'uri', 'value' => Nl2Sparql::RES . 'province/aceh'], 'label' => ['type' => 'literal', 'value' => 'Aceh']],
                    ],
                ))
                ->push($this->jawabanFuseki(
                    ['museum', 'nama', 'kota', 'provinsi'],
                    [
                        ['museum' => ['type' => 'uri', 'value' => Nl2Sparql::RES . 'museum/museum-negeri-aceh'], 'nama' => ['type' => 'literal', 'value' => 'Museum Negeri Aceh'], 'kota' => ['type' => 'literal', 'value' => 'Banda Aceh'], 'provinsi' => ['type' => 'literal', 'value' => 'Aceh']],
                    ],
                )),
        ]);

        $response = $this->get('/tanya?q=' . urlencode('museum di Aceh'));

        $response->assertOk();
        $response->assertSee('Ditemukan 1 museum di provinsi Aceh:', false);
        $response->assertSee('<a href="/museum/museum-negeri-aceh">Museum Negeri Aceh</a>', false);
        $response->assertDontSee('Baris hasil', false);
    }

    #[Test]
    public function fuseki_mati_dijawab_jujur_bukan_error_500(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/museum/query' => fn() => throw new ConnectionException('connection refused'),
        ]);

        $response = $this->get('/tanya?q=' . urlencode('museum di Aceh'));

        $response->assertOk();
        $response->assertSee('Basis data museum tidak dapat dihubungi', false);
    }

    #[Test]
    public function pertanyaan_belum_dikenali_tidak_menyentuh_fuseki(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->get('/tanya?q=' . urlencode('siapa presiden pertama Indonesia'));

        $response->assertOk();
        $response->assertSee('Bentuk pertanyaan ini belum dikenali.', false);
        Http::assertNothingSent();
    }

    #[Test]
    public function filter_tahun_berdiri_dijawab_jujur_tanpa_menyentuh_fuseki(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->get('/tanya?q=' . urlencode('museum yang berdiri tahun 1983'));

        $response->assertOk();
        $response->assertSee('belum didukung', false);
        Http::assertNothingSent();
    }

    #[Test]
    public function pertanyaan_kosong_tidak_menyentuh_fuseki(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->get('/tanya?q=' . urlencode('   '));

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

        $response = $this->get('/tanya?q=' . urlencode('museum di AntahBerantah'));

        $response->assertOk();
        $response->assertSee('Tidak ditemukan di graf.', false);
    }

    #[Test]
    public function nama_museum_dalam_jawaban_bisa_diklik_ke_halaman_detail(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/museum/query' => Http::sequence()
                ->push($this->jawabanFuseki(
                    ['iri', 'label'],
                    [
                        ['iri' => ['type' => 'uri', 'value' => Nl2Sparql::RES . 'museum/museum-negeri-jambi'], 'label' => ['type' => 'literal', 'value' => 'Museum Negeri Jambi']],
                    ],
                ))
                ->push($this->jawabanFuseki(
                    ['terkait', 'nama'],
                    [
                        ['terkait' => ['type' => 'uri', 'value' => Nl2Sparql::RES . 'museum/museum-siginjai'], 'nama' => ['type' => 'literal', 'value' => 'Museum Siginjai']],
                    ],
                )),
        ]);

        $response = $this->get('/tanya?q=' . urlencode('museum yang terkait dengan Museum Negeri Jambi'));

        $response->assertOk();
        $response->assertSee('href="/museum/museum-siginjai"', false);
        $response->assertSee('Museum Siginjai', false);
    }

    #[Test]
    public function blok_bukti_graf_tidak_ditampilkan_lagi(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/museum/query' => Http::sequence()
                ->push($this->jawabanFuseki(
                    ['iri', 'label'],
                    [
                        ['iri' => ['type' => 'uri', 'value' => Nl2Sparql::RES . 'museum/museum-negeri-jambi'], 'label' => ['type' => 'literal', 'value' => 'Museum Negeri Jambi']],
                    ],
                ))
                ->push($this->jawabanFuseki(
                    ['terkait', 'nama'],
                    [
                        ['terkait' => ['type' => 'uri', 'value' => Nl2Sparql::RES . 'museum/museum-siginjai'], 'nama' => ['type' => 'literal', 'value' => 'Museum Siginjai']],
                    ],
                )),
        ]);

        $response = $this->get('/tanya?q=' . urlencode('museum yang terkait dengan Museum Negeri Jambi'));

        $response->assertOk();
        $response->assertDontSee('Baris hasil', false);
        $response->assertDontSee('Sumber (IRI di graf)', false);
        $response->assertDontSee('<table', false);
        $response->assertDontSee(Nl2Sparql::RES . 'museum/museum-siginjai', false);
        $response->assertSee('Museum Siginjai', false);
    }
}