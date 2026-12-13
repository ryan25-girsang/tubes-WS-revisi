<?php

namespace Tests\Unit;

use App\Semantic\Queries\MuseumQueries;
use App\Services\FusekiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MuseumQueriesTest extends TestCase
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

    private function queries(): MuseumQueries
    {
        return new MuseumQueries(new FusekiClient(
            'http://fuseki.test/museum/query',
            'http://fuseki.test/museum/update',
            'http://fuseki.test/museum/data',
            10,
        ));
    }

    /**
     * @param  array<int, array<string, string|null>>  $baris
     * @param  array<int, string>  $vars
     */
    private function fuseki(array $baris, array $vars): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => $vars],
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

    public function test_query_museum_mengambil_ukuran_kategori_dan_fasilitas(): void
    {
        $q = $this->queries()->museumQuery('museum-negeri-aceh');

        $this->assertStringContainsString('sdp:collectionSize', $q);
        $this->assertStringContainsString('sdp:collectionCategory', $q);
        $this->assertStringContainsString('sdp:facilityName', $q);
    }

    public function test_museum_mengembalikan_ukuran_kategori_dan_fasilitas(): void
    {
        $baris = [];
        foreach ([['Etnografi', 'etnografika', null], ['Seni & Budaya', 'filologika', 'perpustakaan']] as [$tema, $kategori, $fasilitas]) {
            $baris[] = [
                'museum' => 'https://museumsumatera.id/resource/museum/museum-negeri-aceh',
                'nama' => 'Museum Negeri Aceh', 'kota' => 'Banda Aceh', 'provinsi' => 'Aceh',
                'tema' => $tema, 'era' => 'Kolonial', 'tahun' => '1915',
                'deskripsi' => 'Deskripsi.', 'alamat' => 'Jl. Uji', 'lat' => '5.5', 'lon' => '95.3',
                'verifikasi' => 'terverifikasi', 'bab' => '1', 'judulBab' => 'Dari Pelabuhan',
                'sejarah' => 'Sejarah.', 'ukuranKoleksi' => '6038',
                'kategori' => $kategori, 'fasilitas' => $fasilitas,
            ];
        }

        $this->fuseki($baris, ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'deskripsi',
            'alamat', 'lat', 'lon', 'verifikasi', 'bab', 'judulBab', 'sejarah',
            'ukuranKoleksi', 'kategori', 'fasilitas']);

        $m = $this->queries()->museum('museum-negeri-aceh');

        $this->assertNotNull($m);
        $this->assertSame(6038, $m['ukuranKoleksi']);
        $this->assertSame(['etnografika', 'filologika'], $m['kategori']);
        $this->assertSame(['perpustakaan'], $m['fasilitas']);
        $this->assertSame(['Etnografi', 'Seni & Budaya'], $m['tema']);
    }

    public function test_query_pameran_mengambil_penanda_andalan(): void
    {
        $this->assertStringContainsString('sdp:exhibitHighlight', $this->queries()->exhibitsQuery('museum-a'));
    }

    public function test_pameran_menandai_benda_andalan_dan_mengurutkannya_lebih_dulu(): void
    {
        $this->fuseki([
            ['judul' => 'Gedung Pameran', 'deskripsi' => 'Gedung.', 'periode' => '1970',
                'asal' => 'Pelita', 'bahan' => 'beton', 'andalan' => 'false'],
            ['judul' => 'Lonceng Cakra Donya', 'deskripsi' => 'Perunggu.', 'periode' => 'abad 15',
                'asal' => 'Pasai', 'bahan' => 'perunggu', 'andalan' => 'true'],
        ], ['judul', 'deskripsi', 'periode', 'asal', 'bahan', 'andalan']);

        $pameran = $this->queries()->exhibits('museum-a');

        $this->assertTrue($pameran[0]['andalan']);
        $this->assertSame('Lonceng Cakra Donya', $pameran[0]['judul']);
        $this->assertFalse($pameran[1]['andalan']);
    }

    public function test_query_galeri_mengambil_keterangan_dan_sumber_foto(): void
    {
        $q = $this->queries()->galleryQuery('museum-a');

        $this->assertStringContainsString('sdp:imageTitle', $q);
        $this->assertStringContainsString('sdp:imageCaption', $q);
        $this->assertStringContainsString('sdp:imageSource', $q);
    }

    public function test_galeri_mengembalikan_judul_keterangan_dan_sumber(): void
    {
        $this->fuseki([
            ['index' => '1', 'url' => '/images/1.jpg', 'alt' => 'Alt', 'judul' => 'Gedung pameran tetap',
                'latar' => 'Latar.', 'periode' => '1915', 'kredit' => 'Si Gam', 'lisensi' => 'CC BY-SA 3.0',
                'lisensiUrl' => 'https://license.example', 'keterangan' => 'Museum Aceh di Banda Aceh',
                'sumberFoto' => 'https://commons.example/foto'],
        ], ['index', 'url', 'alt', 'judul', 'latar', 'periode', 'kredit', 'lisensi',
            'lisensiUrl', 'keterangan', 'sumberFoto']);

        $galeri = $this->queries()->gallery('museum-a');

        $this->assertCount(1, $galeri);
        $this->assertSame('Gedung pameran tetap', $galeri[0]['judul']);
        $this->assertSame('Museum Aceh di Banda Aceh', $galeri[0]['keterangan']);
        $this->assertSame('https://commons.example/foto', $galeri[0]['sumberFoto']);
    }
}
