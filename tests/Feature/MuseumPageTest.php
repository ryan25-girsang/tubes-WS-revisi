<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MuseumPageTest extends TestCase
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
     * @param  array<int, array<string, string|null>>  $museum
     * @param  array<int, array<string, string|null>>  $pameran
     * @param  array<int, array<string, string|null>>  $galeri
     * @param  array<int, array<string, string|null>>  $sumber
     */
    private function fuseki(array $museum, array $pameran = [], array $galeri = [], array $sumber = []): void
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
            ->push($jawab($museum, ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun',
                'deskripsi', 'alamat', 'lat', 'lon', 'verifikasi', 'bab', 'judulBab', 'sejarah',
                'ukuranKoleksi', 'kategori', 'fasilitas']))
            ->push($jawab($pameran, ['judul', 'deskripsi', 'periode', 'asal', 'bahan', 'andalan']))
            ->push($jawab($galeri, ['index', 'url', 'alt', 'judul', 'latar', 'periode', 'kredit',
                'lisensi', 'lisensiUrl', 'keterangan', 'sumberFoto']))
            ->push($jawab([], ['indexFoto', 'urutan', 'teks']))
            ->push($jawab($sumber, ['label', 'url']))
            ->push('', 200, ['Content-Type' => 'text/turtle'])
            ->whenEmpty(Http::response(['head' => ['vars' => []], 'results' => ['bindings' => []]]));
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function museumAceh(array $override = []): array
    {
        $baris = [];
        foreach ([['Etnografi', 'etnografika', null], ['Seni & Budaya', 'filologika', null]] as [$tema, $kategori, $fasilitas]) {
            $baris[] = array_merge([
                'museum' => 'https://museumsumatera.id/resource/museum/museum-negeri-aceh',
                'nama' => 'Museum Negeri Aceh', 'kota' => 'Banda Aceh', 'provinsi' => 'Aceh',
                'tema' => $tema, 'era' => 'Kolonial', 'tahun' => '1915',
                'deskripsi' => 'Deskripsi museum.', 'alamat' => 'Jl. Uji', 'lat' => '5.5483',
                'lon' => '95.3238', 'verifikasi' => 'terverifikasi', 'bab' => '1',
                'judulBab' => 'Dari Pelabuhan ke Pedalaman', 'sejarah' => 'Sejarah museum.',
                'ukuranKoleksi' => '6038', 'kategori' => $kategori, 'fasilitas' => $fasilitas,
            ], $override);
        }

        return $baris;
    }

    public function test_papan_ringkas_menampilkan_ukuran_koleksi(): void
    {
        $this->fuseki($this->museumAceh());

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertSee('6.038')
            ->assertSee('Ukuran koleksi');
    }

    public function test_kategori_koleksi_tampil_sebagai_chip(): void
    {
        $this->fuseki($this->museumAceh());

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertSee('etnografika')
            ->assertSee('filologika');
    }

    public function test_benda_andalan_diberi_lencana(): void
    {
        $this->fuseki($this->museumAceh(), [
            ['judul' => 'Lonceng Cakra Donya', 'deskripsi' => 'Perunggu.', 'periode' => 'abad 15',
                'asal' => 'Pasai', 'bahan' => 'perunggu', 'andalan' => 'true'],
            ['judul' => 'Gedung Pameran', 'deskripsi' => 'Gedung.', 'periode' => '1970',
                'asal' => 'Pelita', 'bahan' => 'beton', 'andalan' => 'false'],
        ]);

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertSee('Benda andalan')
            ->assertSee('Lonceng Cakra Donya');
    }

    public function test_galeri_menampilkan_judul_keterangan_dan_sumber_foto(): void
    {
        $this->fuseki($this->museumAceh(), [], [[
            'index' => '1', 'url' => '/images/museums/museum-negeri-aceh/1.jpg',
            'alt' => 'Foto museum', 'judul' => 'Gedung pameran tetap',
            'latar' => 'Latar belakang.', 'periode' => '1915', 'kredit' => 'Si Gam',
            'lisensi' => 'CC BY-SA 3.0', 'lisensiUrl' => 'https://license.example',
            'keterangan' => 'Museum Aceh di Banda Aceh',
            'sumberFoto' => 'https://commons.example/foto',
        ]]);

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertSee('Gedung pameran tetap')
            ->assertSee('Museum Aceh di Banda Aceh')
            ->assertSee('https://commons.example/foto', false);
    }

    public function test_bagian_lokasi_menampilkan_alamat_koordinat_dan_tautan_peta(): void
    {
        $this->fuseki($this->museumAceh());

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertSee('Lokasi')
            ->assertSee('Jl. Uji')
            ->assertSee('5.5483')
            ->assertSee('95.3238')
            ->assertSee('href="/peta"', false)
            // Peta SVG sudah dibuang; partial itu tidak boleh dipanggil lagi.
            ->assertDontSee('peta-svg', false);
    }

    public function test_bagian_fasilitas_tidak_tampil_bila_kosong(): void
    {
        $this->fuseki($this->museumAceh());

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertDontSee('Fasilitas');
    }

    public function test_bagian_fasilitas_tampil_bila_ada(): void
    {
        $this->fuseki($this->museumAceh(['fasilitas' => 'perpustakaan']));

        $this->get('/museum/museum-negeri-aceh')
            ->assertOk()
            ->assertSee('Fasilitas')
            ->assertSee('perpustakaan');
    }
}
