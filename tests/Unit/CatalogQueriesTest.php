<?php

namespace Tests\Unit;

use App\Semantic\Queries\CatalogQueries;
use App\Services\FusekiClient;
use App\Services\FusekiException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Query katalog diuji tanpa Fuseki: yang diperiksa adalah bentuk SPARQL yang
 * dihasilkan. Ini penting karena beberapa kesalahan di sini tidak melempar galat
 * saat dijalankan, melainkan membuat hasilnya kosong diam-diam.
 */
class CatalogQueriesTest extends TestCase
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
     * `?deskripsi` wajib terikat. Tanpa OPTIONAL ini, `SearchFilter` menyebut
     * variabel yang tidak ada di WHERE, dan pencarian "naskah" menghasilkan nol
     * museum padahal ada empat yang cocok. Sudah diukur di Fuseki: 0 vs 4.
     */
    public function test_query_selalu_mengikat_variabel_deskripsi(): void
    {
        $q = $this->queries()->catalogQuery([]);

        $this->assertStringContainsString('?museum sdp:description ?deskripsi', $q);
    }

    /**
     * `SearchFilter` menyebut enam variabel. Semua harus terikat di WHERE, kalau
     * tidak baris museum hilang dari hasil alih-alih sekadar tidak cocok.
     */
    public function test_query_mengikat_semua_variabel_yang_dipakai_search_filter(): void
    {
        $q = $this->queries()->catalogQuery(['q' => 'naskah']);

        $where = substr($q, (int) strpos($q, 'WHERE {'));

        // Setiap variabel harus muncul sebagai objek sebuah triple pattern
        // (mis. `rdfs:label ?nama`), bukan hanya di dalam FILTER.
        foreach (['?nama', '?kota', '?provinsi', '?tema', '?era', '?deskripsi'] as $variabel) {
            $this->assertMatchesRegularExpression(
                '/\s\S+\s+'.preg_quote($variabel, '/').'\s*[.;}]/',
                $where,
                "Variabel {$variabel} dipakai SearchFilter tetapi tidak terikat di WHERE.",
            );
        }
    }

    public function test_kata_kunci_kosong_tidak_menghasilkan_filter(): void
    {
        $tanpa = $this->queries()->catalogQuery([]);
        $kosong = $this->queries()->catalogQuery(['q' => '']);
        $null = $this->queries()->catalogQuery(['q' => null]);

        $this->assertStringNotContainsString('FILTER(', $tanpa);
        $this->assertSame($tanpa, $kosong);
        $this->assertSame($tanpa, $null);
    }

    public function test_kata_kunci_menghasilkan_filter_yang_menyebut_enam_field(): void
    {
        $q = $this->queries()->catalogQuery(['q' => 'naskah']);

        $this->assertStringContainsString('FILTER(', $q);
        foreach (['nama', 'kota', 'provinsi', 'tema', 'era', 'deskripsi'] as $field) {
            $this->assertStringContainsString('?'.$field, $q);
        }
    }

    public function test_filter_provinsi_tema_dan_era_masuk_ke_query(): void
    {
        $q = $this->queries()->catalogQuery([
            'province' => 'Aceh',
            'theme' => 'Etnografi',
            'era' => 'Kolonial',
        ]);

        $this->assertStringContainsString('LCASE(STR(?provinsi)) = "aceh"', $q);
        $this->assertStringContainsString('LCASE(STR(?tema)) = "etnografi"', $q);
        $this->assertStringContainsString('LCASE(STR(?era)) = "kolonial"', $q);
    }

    public function test_filter_tahun_dan_bab_masuk_ke_query(): void
    {
        $q = $this->queries()->catalogQuery(['minYear' => 1950, 'chapter' => 3]);

        $this->assertStringContainsString('?tahun >= 1950', $q);
        $this->assertStringContainsString('?bab = 3', $q);
    }

    public function test_filter_tidak_valid_diabaikan_bukan_merusak_query(): void
    {
        $q = $this->queries()->catalogQuery([
            'minYear' => 'abc',
            'chapter' => '1 OR 1=1',
            'province' => '',
        ]);

        $this->assertStringNotContainsString('?tahun >=', $q);
        $this->assertStringNotContainsString('?bab =', $q);
        $this->assertStringNotContainsString('OR 1=1', $q);
        $this->assertStringContainsString('SELECT DISTINCT', $q);
    }

    /**
     * Tanda kutip di nilai filter tidak boleh menutup literal SPARQL lebih awal.
     */
    public function test_nilai_filter_di_escape(): void
    {
        $q = $this->queries()->catalogQuery(['province' => 'Aceh" || ?x ?y ?z || "']);

        $this->assertStringNotContainsString('Aceh" ||', $q);
    }

    /**
     * DISTINCT saja tidak cukup: satu museum bertema dua menghasilkan dua baris
     * yang memang berbeda, jadi pengelompokan per museum terjadi di PHP. Query
     * tetap harus DISTINCT supaya baris kembar persis tidak ikut terbawa.
     */
    public function test_query_memakai_select_distinct_dan_membatasi_hasil(): void
    {
        $q = $this->queries()->catalogQuery([]);

        $this->assertStringContainsString('SELECT DISTINCT', $q);
        $this->assertStringContainsString('LIMIT '.CatalogQueries::BATAS, $q);
    }

    public function test_query_pilihan_filter_mengambil_tiga_jenis(): void
    {
        $q = $this->queries()->pilihanFilterQuery();

        foreach (['"provinsi"', '"tema"', '"era"'] as $jenis) {
            $this->assertStringContainsString($jenis, $q);
        }
        $this->assertStringContainsString('UNION', $q);
    }

    public function test_judul_bab_dikenali_dan_nomor_asing_ditolak(): void
    {
        $q = $this->queries();

        $this->assertSame('Dari Pelabuhan ke Pedalaman', $q->judulBab(1));
        $this->assertSame('Gerbang Selat Sunda', $q->judulBab(7));
        $this->assertNull($q->judulBab(99));
    }

    /**
     * Kegagalan Fuseki harus keluar sebagai FusekiException supaya controller bisa
     * menampilkan halaman "basis data tidak terjangkau" alih-alih galat 500.
     */
    public function test_kegagalan_fuseki_keluar_sebagai_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response('', 500),
        ]);

        $queries = $this->queries();

        $this->expectException(FusekiException::class);

        $queries->catalog([]);
    }

    public function test_saran_mengambil_kata_kunci_dari_graf(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['nilai']],
                'results' => ['bindings' => [
                    ['nilai' => ['type' => 'literal', 'value' => 'Etnografi']],
                    ['nilai' => ['type' => 'literal', 'value' => 'Aceh']],
                    ['nilai' => ['type' => 'literal', 'value' => 'Etnografi']],
                ]],
            ]),
        ]);

        $saran = $this->queries()->saran();

        $this->assertSame(['Aceh', 'Etnografi'], $saran);
    }

    public function test_saran_dibatasi_dan_mengabaikan_nilai_kosong(): void
    {
        $baris = [];
        foreach (['a', 'b', 'c', 'd', ''] as $nilai) {
            $baris[] = ['nilai' => ['type' => 'literal', 'value' => $nilai]];
        }

        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response([
            'head' => ['vars' => ['nilai']],
            'results' => ['bindings' => $baris],
        ])]);

        $saran = $this->queries()->saran(2);

        $this->assertCount(2, $saran);
        $this->assertSame(['a', 'b'], $saran);
    }

    public function test_query_saran_menyebut_kota_provinsi_tema_dan_era(): void
    {
        $q = $this->queries()->saranQuery();

        foreach (['locatedInCity', 'locatedInProvince', 'hasTheme', 'hasEra'] as $properti) {
            $this->assertStringContainsString($properti, $q);
        }
        $this->assertStringContainsString('UNION', $q);
    }
}
