<?php

namespace Tests\Unit;

use App\Semantic\Queries\CatalogQueries;
use App\Services\FusekiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PencarianAlasanTest extends TestCase
{
    private function queries(): CatalogQueries
    {
        return new CatalogQueries(new FusekiClient(
            'http://fuseki.test/museum/query',
            'http://fuseki.test/museum/update',
            'http://fuseki.test/museum/data',
            10,
        ));
    }

    /**
     * @param  array<int, array{museum: string, jenis: string, teks: string}>  $baris
     */
    private function balas(array $baris): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response([
            'head' => ['vars' => ['museum', 'jenis', 'teks']],
            'results' => ['bindings' => array_map(fn (array $r): array => [
                'museum' => ['type' => 'uri', 'value' => $r['museum']],
                'jenis' => ['type' => 'literal', 'value' => $r['jenis']],
                'teks' => ['type' => 'literal', 'value' => $r['teks']],
            ], $baris)],
        ])]);
    }

    public function test_query_alasan_memakai_iri_utuh_dan_jenis_yang_terbaca(): void
    {
        $q = $this->queries()->petunjukCocokQuery(['museum-negeri-aceh'], 'lonceng');

        $this->assertStringContainsString('VALUES ?museum { <https://museumsumatera.id/resource/museum/museum-negeri-aceh> }', $q);
        $this->assertStringContainsString('BIND("benda pameran" AS ?jenis)', $q);
        $this->assertStringContainsString('BIND("kategori koleksi" AS ?jenis)', $q);
        $this->assertStringContainsString('BIND("fasilitas" AS ?jenis)', $q);
        $this->assertStringContainsString('BIND("foto" AS ?jenis)', $q);
        $this->assertStringContainsString('BIND("bab" AS ?jenis)', $q);
    }

    public function test_query_alasan_kosong_tanpa_kata_kunci(): void
    {
        $this->assertSame('', $this->queries()->petunjukCocokQuery(['museum-a'], null));
    }

    public function test_alasan_dikelompokkan_per_museum_dan_dibatasi_dua(): void
    {
        $this->balas([
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'jenis' => 'benda pameran', 'teks' => 'Lonceng Cakra Donya'],
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'jenis' => 'benda pameran', 'teks' => 'Meriam'],
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-a', 'jenis' => 'fasilitas', 'teks' => 'perpustakaan'],
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-b', 'jenis' => 'foto', 'teks' => 'Gedung pameran'],
        ]);

        $alasan = $this->queries()->petunjukCocok([
            ['slug' => 'museum-a'], ['slug' => 'museum-b'],
        ], 'lonceng');

        $this->assertCount(2, $alasan['museum-a']);
        $this->assertSame('benda pameran', $alasan['museum-a'][0]['jenis']);
        $this->assertSame('Lonceng Cakra Donya', $alasan['museum-a'][0]['teks']);
        $this->assertSame('fasilitas', $alasan['museum-a'][1]['jenis']);
        $this->assertSame('foto', $alasan['museum-b'][0]['jenis']);
    }
}
