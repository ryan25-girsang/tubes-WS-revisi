<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PetaPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'museum.fuseki.query' => 'http://fuseki.test/museum/query',
            'museum.fuseki.update' => 'http://fuseki.test/museum/update',
            'museum.fuseki.data' => 'http://fuseki.test/museum/data',
        ]);
    }

    /**
     * @param  array<int, array<string, string|null>>  $baris
     * @param  array<int, array{0: string, 1: string}>  $pilihan
     */
    private function fuseki(array $baris, array $pilihan = []): void
    {
        $jawab = function (array $rows, array $vars): array {
            return [
                'head' => ['vars' => $vars],
                'results' => ['bindings' => array_map(
                    fn (array $r): array => array_map(
                        fn ($v): array => ['type' => 'literal', 'value' => (string) $v],
                        $r,
                    ),
                    $rows,
                )],
            ];
        };

        Http::preventStrayRequests();
        Http::fakeSequence('fuseki.test/*')
            ->push($jawab($baris, ['museum', 'nama', 'kota', 'provinsi', 'tema', 'bab', 'lat', 'lon']))
            ->push($jawab(
                array_map(fn (array $p): array => ['jenis' => $p[0], 'nilai' => $p[1]], $pilihan),
                ['jenis', 'nilai'],
            ))
            ->whenEmpty(Http::response(['head' => ['vars' => []], 'results' => ['bindings' => []]]));
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function duaMuseum(): array
    {
        return [
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'nama' => 'Museum A',
                'kota' => 'Banda Aceh', 'provinsi' => 'Aceh', 'tema' => 'Etnografi', 'bab' => '1',
                'lat' => '5.5483', 'lon' => '95.3238'],
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-b', 'nama' => 'Museum B',
                'kota' => 'Bandar Lampung', 'provinsi' => 'Lampung', 'tema' => 'Arkeologi', 'bab' => '7',
                'lat' => '-5.3819', 'lon' => '105.2619'],
        ];
    }

    public function test_halaman_peta_tampil_dengan_titik_museum(): void
    {
        $this->fuseki($this->duaMuseum(), [['provinsi', 'Aceh'], ['provinsi', 'Lampung']]);

        $this->get('/peta')
            ->assertOk()
            ->assertSee('peta-svg', false)
            ->assertSee('Museum A')
            ->assertSee('Museum B')
            ->assertSee('href="/museum/museum-a"', false);
    }

    public function test_titik_diposisikan_dari_koordinat_bukan_ditulis_tangan(): void
    {
        $this->fuseki($this->duaMuseum(), [['provinsi', 'Aceh']]);

        $html = $this->get('/peta')->assertOk()->getContent();

        // Museum B paling selatan, jadi cy-nya harus lebih besar dari Museum A.
        preg_match('/data-bab="1"[\s\S]*?<circle cx="([\d.]+)" cy="([\d.]+)"/', $html, $aceh);
        preg_match('/data-bab="7"[\s\S]*?<circle cx="([\d.]+)" cy="([\d.]+)"/', $html, $lampung);

        $this->assertNotEmpty($aceh, 'Titik Aceh tidak ditemukan di SVG.');
        $this->assertNotEmpty($lampung, 'Titik Lampung tidak ditemukan di SVG.');
        $this->assertGreaterThan((float) $aceh[2], (float) $lampung[2]);
    }

    public function test_daftar_museum_ada_sebagai_alternatif_peta(): void
    {
        $this->fuseki($this->duaMuseum(), [['provinsi', 'Aceh']]);

        $this->get('/peta')
            ->assertOk()
            ->assertSee('class="peta-daftar"', false);
    }

    public function test_filter_provinsi_diteruskan_ke_query(): void
    {
        $this->fuseki($this->duaMuseum(), [['provinsi', 'Aceh']]);

        $this->get('/peta?province=Aceh')->assertOk();

        Http::assertSent(function ($request): bool {
            $query = $request->data()['query'] ?? '';

            return str_contains($query, 'LCASE(STR(?provinsi)) = "aceh"');
        });
    }

    public function test_fuseki_mati_menampilkan_pemberitahuan_bukan_galat(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => fn () => throw new ConnectionException('mati')]);

        $this->get('/peta')
            ->assertOk()
            ->assertSee('tidak dapat dihubungi')
            ->assertDontSee('FusekiException');
    }

    public function test_kata_kunci_html_di_filter_tidak_dicetak_mentah(): void
    {
        $this->fuseki($this->duaMuseum(), []);

        $this->get('/peta?province=%3Cscript%3Ealert(1)%3C%2Fscript%3E')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
