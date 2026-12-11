<?php

namespace Tests\Feature;

use App\Semantic\FakeSparqlRunner;
use App\Semantic\Nl2Sparql;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Nl2SparqlTest extends TestCase
{
    private Nl2Sparql $nl;

    private FakeSparqlRunner $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nl = new Nl2Sparql();
        $this->fake = new FakeSparqlRunner();
    }

    private function jawab(string $pertanyaan): array
    {
        return $this->nl->jawab($pertanyaan, fn (string $q): array => $this->fake->run($q));
    }

    #[Test]
    public function museum_di_aceh_mengembalikan_empat_museum(): void
    {
        $h = $this->jawab('museum di Aceh');

        $this->assertSame(1, $h['pola']);
        $this->assertTrue($h['lolos']);
        $this->assertCount(4, $h['baris']);
        $this->assertStringContainsString('Ditemukan 4 museum di provinsi Aceh', $h['jawaban']);
    }

    #[Test]
    public function museum_di_provinsi_tidak_dikenal_tetap_dijalankan_dan_jawab_tidak_ditemukan(): void
    {
        $h = $this->jawab('museum di AntahBerantah');

        $this->assertSame(1, $h['pola']);
        $this->assertTrue($h['lolos']);
        $this->assertSame('Tidak ditemukan di graf.', $h['jawaban']);
        $this->assertStringContainsString('FILTER(STR(?provinsi) = "AntahBerantah")', $h['query']);
    }

    #[Test]
    public function museum_bertema_menggunakan_filter_exists(): void
    {
        $h = $this->jawab('museum tema etnografi');

        $this->assertSame(2, $h['pola']);
        $this->assertTrue($h['lolos']);
        $this->assertCount(15, $h['baris']);
        $this->assertStringContainsString('FILTER EXISTS', $h['query']);
    }

    #[Test]
    public function jumlah_museum_per_provinsi_mengembalikan_sepuluh_baris(): void
    {
        $h = $this->jawab('jumlah museum per provinsi');

        $this->assertSame(3, $h['pola']);
        $this->assertCount(10, $h['baris']);
        $this->assertStringContainsString('total 28 museum', $h['jawaban']);
    }

    #[Test]
    public function provinsi_terbanyak_adalah_sumatera_utara(): void
    {
        $h = $this->jawab('provinsi dengan museum terbanyak');

        $this->assertSame(4, $h['pola']);
        $this->assertCount(1, $h['baris']);
        $this->assertSame('Sumatera Utara', $h['baris'][0]['provinsi']);
        $this->assertSame('5', $h['baris'][0]['jumlah']);
    }

    #[Test]
    public function tahun_berdiri_museum_negeri_aceh_1915(): void
    {
        $h = $this->jawab('kapan Museum Negeri Aceh berdiri');

        $this->assertSame(5, $h['pola']);
        $this->assertSame('Museum Negeri Aceh berdiri tahun 1915.', $h['jawaban']);
    }

    #[Test]
    public function tahun_berdiri_tidak_tercatat_untuk_museum_tanpa_tahun(): void
    {
        $h = $this->jawab('kapan Museum Sisingamangaraja XII berdiri');

        $this->assertSame(5, $h['pola']);
        $this->assertStringContainsString('tidak tercatat di graf', $h['jawaban']);
    }

    #[Test]
    public function museum_terkait_jambi_mengembalikan_siginjai(): void
    {
        $h = $this->jawab('museum yang terkait dengan Museum Negeri Jambi');

        $this->assertSame(6, $h['pola']);
        $this->assertCount(1, $h['baris']);
        $this->assertSame('Museum Siginjai', $h['baris'][0]['nama']);
    }

    #[Test]
    public function museum_terkait_tanpa_relasi_menjawab_jujur(): void
    {
        $h = $this->jawab('museum yang terkait dengan Museum Negeri Aceh');

        $this->assertSame(6, $h['pola']);
        $this->assertCount(0, $h['baris']);
        $this->assertStringContainsString('Relasi eksplisit untuk Museum Negeri Aceh tidak ada di graf', $h['jawaban']);
    }

    #[Test]
    public function pertanyaan_di_luar_pola_menjawab_belum_dikenali(): void
    {
        $h = $this->jawab('siapa presiden pertama Indonesia');

        $this->assertNull($h['pola']);
        $this->assertFalse($h['lolos']);
        $this->assertStringContainsString('belum dikenali', $h['jawaban']);
        $this->assertStringContainsString('museum di <nama provinsi>', $h['jawaban']);
    }

    #[Test]
    public function label_museum_panjang_menang_dari_label_provinsi(): void
    {
        $h = $this->jawab('kapan Museum Negeri Provinsi Sumatera Utara berdiri');

        $this->assertSame('Museum Negeri Provinsi Sumatera Utara berdiri tahun 1954.', $h['jawaban']);
    }

    #[Test]
    public function pertanyaan_kosong_ditangani(): void
    {
        $h = $this->jawab('   ');

        $this->assertNull($h['pola']);
        $this->assertStringContainsString('Tulis pertanyaan', $h['jawaban']);
    }

    #[Test]
    public function semua_query_hasilan_lolos_guard(): void
    {
        $pertanyaan = [
            'museum di Aceh',
            'museum tema etnografi',
            'jumlah museum per provinsi',
            'provinsi dengan museum terbanyak',
            'kapan Museum Negeri Aceh berdiri',
            'museum yang terkait dengan Museum Negeri Jambi',
        ];

        foreach ($pertanyaan as $t) {
            $h = $this->jawab($t);
            $this->assertTrue($h['lolos'], "query untuk '{$t}' ditolak: ".$h['pesan']);
            $this->assertNotSame('', $h['query']);
        }
    }

    #[Test]
    public function guard_menolak_tanpa_limit(): void
    {
        $c = $this->nl->periksa('SELECT ?s WHERE { ?s ?p ?o }');

        $this->assertFalse($c['lolos']);
        $this->assertStringContainsString('wajib LIMIT', $c['pesan']);
    }

    #[Test]
    public function guard_menolak_limit_melebihi_batas(): void
    {
        $c = $this->nl->periksa('SELECT ?s WHERE { ?s ?p ?o } LIMIT 500');

        $this->assertFalse($c['lolos']);
        $this->assertStringContainsString('melebihi batas', $c['pesan']);
    }

    #[Test]
    public function guard_menolak_selain_select(): void
    {
        foreach ([
            'DELETE WHERE { ?s ?p ?o } LIMIT 10',
            'INSERT DATA { <a> <b> <c> }',
            'DROP GRAPH <x>',
            'CONSTRUCT { ?s ?p ?o } WHERE { ?s ?p ?o } LIMIT 10',
            'DESCRIBE <https://museumsumatera.id/resource/museum-negeri-aceh>',
        ] as $q) {
            $c = $this->nl->periksa($q);
            $this->assertFalse($c['lolos'], $q);
            $this->assertStringContainsString('hanya SELECT', $c['pesan']);
        }
    }

    #[Test]
    public function guard_menolak_kurung_tidak_seimbang(): void
    {
        $c = $this->nl->periksa('SELECT ?s WHERE { ?s ?p ?o LIMIT 10');

        $this->assertFalse($c['lolos']);
        $this->assertStringContainsString('tidak seimbang', $c['pesan']);
    }

    #[Test]
    public function guard_menolak_iri_tidak_dikenal(): void
    {
        $c = $this->nl->periksa(
            "PREFIX sdp: <https://museumsumatera.id/ontology#>\nSELECT ?s WHERE { ?s sdp:namaLengkap ?o } LIMIT 10"
        );

        $this->assertFalse($c['lolos']);
        $this->assertStringContainsString('sdp:namaLengkap', $c['pesan']);
    }

    #[Test]
    public function guard_meloloskan_query_valid(): void
    {
        $c = $this->nl->periksa(
            "PREFIX sdp: <https://museumsumatera.id/ontology#>\nSELECT ?s WHERE { ?s a sdp:Museum } LIMIT 10"
        );

        $this->assertTrue($c['lolos']);
    }
}
