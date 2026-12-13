<?php

namespace Tests\Unit;

use App\Semantic\Queries\PetaQueries;
use App\Services\FusekiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PetaQueriesTest extends TestCase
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

    private function queries(): PetaQueries
    {
        return new PetaQueries(new FusekiClient(
            'http://fuseki.test/museum/query',
            'http://fuseki.test/museum/update',
            'http://fuseki.test/museum/data',
            10,
        ));
    }

    /**
     * @param  array<int, array<string, string|null>>  $baris
     */
    private function fuseki(array $baris): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['museum', 'nama', 'kota', 'provinsi', 'tema', 'bab', 'lat', 'lon']],
                'results' => ['bindings' => array_map(
                    fn (array $r): array => array_map(
                        fn ($v): array => ['type' => 'literal', 'value' => (string) $v],
                        $r,
                    ),
                    $baris,
                )],
            ]),
        ]);
    }

    public function test_query_mewajibkan_koordinat(): void
    {
        $q = $this->queries()->titikQuery([]);

        // Tanpa syarat ini, museum tanpa koordinat akan digambar di titik (0,0).
        $this->assertStringContainsString('sdp:latitude ?lat', $q);
        $this->assertStringContainsString('sdp:longitude ?lon', $q);
        $this->assertStringNotContainsString('OPTIONAL { ?museum sdp:latitude', $q);
    }

    public function test_titik_mengelompokkan_museum_bertema_dua(): void
    {
        $this->fuseki([
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'nama' => 'Museum A',
                'kota' => 'Banda Aceh', 'provinsi' => 'Aceh', 'tema' => 'Etnografi', 'bab' => '1',
                'lat' => '5.5483', 'lon' => '95.3238'],
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'nama' => 'Museum A',
                'kota' => 'Banda Aceh', 'provinsi' => 'Aceh', 'tema' => 'Seni & Budaya', 'bab' => '1',
                'lat' => '5.5483', 'lon' => '95.3238'],
        ]);

        $titik = $this->queries()->titik([]);

        $this->assertCount(1, $titik);
        $this->assertSame('museum-a', $titik[0]['slug']);
        $this->assertSame(['Etnografi', 'Seni & Budaya'], $titik[0]['tema']);
        $this->assertSame(5.5483, $titik[0]['lat']);
        $this->assertSame(95.3238, $titik[0]['lon']);
    }

    public function test_museum_tanpa_koordinat_tidak_menghasilkan_titik(): void
    {
        $this->fuseki([
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'nama' => 'Museum A',
                'kota' => 'Banda Aceh', 'provinsi' => 'Aceh', 'tema' => 'Etnografi', 'bab' => '1',
                'lat' => null, 'lon' => null],
        ]);

        $this->assertSame([], $this->queries()->titik([]));
    }

    public function test_filter_provinsi_dan_bab_masuk_ke_query(): void
    {
        $q = $this->queries()->titikQuery(['province' => 'Aceh', 'chapter' => 2]);

        $this->assertStringContainsString('LCASE(STR(?provinsi)) = "aceh"', $q);
        $this->assertStringContainsString('?bab = 2', $q);
    }

    public function test_proyeksi_memetakan_koordinat_ke_viewbox(): void
    {
        $q = $this->queries();

        $kiriAtas = $q->proyeksi(6.2, 94.5);
        $this->assertEqualsWithDelta(0.0, $kiriAtas['x'], 0.01);
        $this->assertEqualsWithDelta(0.0, $kiriAtas['y'], 0.01);

        $kananBawah = $q->proyeksi(-6.2, 106.5);
        $this->assertEqualsWithDelta(600.0, $kananBawah['x'], 0.01);
        $this->assertEqualsWithDelta(720.0, $kananBawah['y'], 0.01);
    }

    public function test_proyeksi_menjepit_koordinat_di_luar_kotak_batas(): void
    {
        $titik = $this->queries()->proyeksi(90.0, 0.0);

        $this->assertGreaterThanOrEqual(0.0, $titik['x']);
        $this->assertLessThanOrEqual(600.0, $titik['x']);
        $this->assertGreaterThanOrEqual(0.0, $titik['y']);
        $this->assertLessThanOrEqual(720.0, $titik['y']);
    }
}
