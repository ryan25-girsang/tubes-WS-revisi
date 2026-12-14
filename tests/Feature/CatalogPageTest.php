<?php

namespace Tests\Feature;

use App\Semantic\Queries\CatalogQueries;
use App\Services\FusekiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Halaman katalog diuji pada level HTTP dengan balasan Fuseki palsu. Yang dijaga
 * di sini adalah hal-hal yang tidak terlihat dari query saja: museum bertema dua
 * tidak boleh muncul sebagai dua kartu, kata kunci harus diteruskan ke query, dan
 * Fuseki yang mati harus menghasilkan halaman yang tetap terbaca.
 */
class CatalogPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // FusekiClient dibangun dari config, jadi endpoint-nya diarahkan ke host
        // palsu supaya Http::fake() bisa mencegat tanpa menyentuh server asli.
        config([
            'museum.fuseki.query' => 'http://fuseki.test/museum/query',
            'museum.fuseki.update' => 'http://fuseki.test/museum/update',
            'museum.fuseki.data' => 'http://fuseki.test/museum/data',
        ]);
    }

    /**
     * Baris Fuseki palsu. Satu museum sengaja punya dua tema (dua baris) karena
     * itulah bentuk balasan yang sebenarnya untuk 21 dari 28 museum.
     *
     * @param  array<int, array<string, string|null>>  $baris
     */
    private function fuseki(array $baris): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'foto', 'verifikasi']],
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

    /**
     * @return array<int, array<string, string|null>>
     */
    private function museumBertemaDua(): array
    {
        $baris = [];
        foreach (['Etnografi', 'Seni & Budaya'] as $tema) {
            $baris[] = [
                'museum' => 'https://museumsumatera.id/resource/museum/museum-negeri-aceh',
                'nama' => 'Museum Negeri Aceh',
                'kota' => 'Banda Aceh',
                'provinsi' => 'Aceh',
                'tema' => $tema,
                'era' => 'Kolonial',
                'tahun' => '1915',
                'foto' => '/images/museums/museum-negeri-aceh/1.jpg',
                'verifikasi' => 'terverifikasi',
            ];
        }

        return $baris;
    }

    public function test_katalog_menampilkan_kartu_museum(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/katalog')
            ->assertOk()
            ->assertSee('Museum Negeri Aceh')
            ->assertSee('Banda Aceh')
            ->assertSee('Katalog');
    }

    /**
     * Museum bertema dua keluar sebagai dua baris dari Fuseki. Tanpa pengelompokan
     * per museum, kartunya muncul dua kali di halaman.
     */
    public function test_museum_bertema_dua_hanya_muncul_satu_kartu(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $html = $this->get('/katalog')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'class="museum"'));
        $this->assertStringContainsString('Etnografi', $html);
        $this->assertStringContainsString('Seni &amp; Budaya', $html);
    }

    /**
     * `?deskripsi` hanya untuk pencarian. Kalau ikut ditampilkan, kartu jadi penuh
     * teks panjang — dan itu yang diminta untuk dihindari.
     */
    public function test_deskripsi_tidak_ditampilkan_di_kartu(): void
    {
        $baris = $this->museumBertemaDua();
        $baris[0]['deskripsi'] = 'Deskripsi panjang yang hanya untuk pencarian.';

        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'foto', 'verifikasi', 'deskripsi']],
                'results' => ['bindings' => array_map(
                    fn (array $r): array => array_map(fn ($v): array => ['type' => 'literal', 'value' => (string) $v], $r),
                    $baris,
                )],
            ]),
        ]);

        $this->get('/katalog')
            ->assertOk()
            ->assertDontSee('Deskripsi panjang yang hanya untuk pencarian.');
    }

    public function test_kata_kunci_diteruskan_ke_query_dan_mengisi_kotak_cari(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/katalog?q=naskah')
            ->assertOk()
            ->assertSee('naskah')
            ->assertSee('value="naskah"', false);

        Http::assertSent(function ($request): bool {
            $query = $request->data()['query'] ?? '';

            return str_contains($query, 'CONTAINS(LCASE(STR(?nama)), "naskah")')
                && str_contains($query, '?museum sdp:description ?deskripsi');
        });
    }

    public function test_kotak_cari_katalog_mengarah_ke_katalog(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/katalog')
            ->assertOk()
            ->assertSee('class="search-box"', false)
            ->assertSee('action="/katalog"', false)
            ->assertDontSee('action="/cari"', false);
    }

    public function test_filter_provinsi_dan_bab_masuk_ke_query(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/katalog?province=Aceh&chapter=1')->assertOk();

        Http::assertSent(function ($request): bool {
            $query = $request->data()['query'] ?? '';

            return str_contains($query, 'LCASE(STR(?provinsi)) = "aceh"')
                && str_contains($query, '?bab = 1');
        });
    }

    /**
     * Pilihan filter datang dari graf. Halaman tetap harus tampil walau query
     * pilihan filter gagal, karena itu query terpisah.
     */
    public function test_pilihan_filter_diambil_dari_graf(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('fuseki.test/*')
            ->push([
                'head' => ['vars' => ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'foto', 'verifikasi']],
                'results' => ['bindings' => []],
            ])
            ->push([
                'head' => ['vars' => ['jenis', 'nilai']],
                'results' => ['bindings' => [
                    ['jenis' => ['type' => 'literal', 'value' => 'provinsi'], 'nilai' => ['type' => 'literal', 'value' => 'Aceh']],
                    ['jenis' => ['type' => 'literal', 'value' => 'tema'], 'nilai' => ['type' => 'literal', 'value' => 'Etnografi']],
                ]],
            ]);

        $this->get('/katalog')
            ->assertOk()
            ->assertSee('Aceh')
            ->assertSee('Etnografi');
    }

    /**
     * Fuseki mati tidak boleh jadi galat 500: halaman memberi tahu pembaca bahwa
     * basis data tidak terjangkau, dan filter tetap tampil.
     */
    public function test_fuseki_mati_menampilkan_pemberitahuan_bukan_galat(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 500)]);

        $this->get('/katalog')
            ->assertOk()
            ->assertSee('tidak dapat dihubungi')
            ->assertSee('class="catalog-filter"', false);
    }

    /**
     * Query pilihan filter adalah query terpisah. Kalau query itu gagal, hasil
     * katalog yang sudah didapat tetap harus tampil, bukan diganti pemberitahuan
     * "tidak dapat dihubungi" yang menyembunyikan daftar.
     */
    public function test_hasil_katalog_tetap_tampil_saat_query_pilihan_filter_gagal(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => function ($request) {
            $query = $request->data()['query'] ?? '';

            if (str_contains($query, 'UNION')) {
                throw new ConnectionException('mati');
            }

            return Http::response([
                'head' => ['vars' => ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'foto', 'verifikasi']],
                'results' => ['bindings' => array_map(
                    fn (array $r): array => array_map(
                        fn ($v): array => ['type' => 'literal', 'value' => (string) $v],
                        $r,
                    ),
                    $this->museumBertemaDua(),
                )],
            ]);
        }]);

        $this->get('/katalog')
            ->assertOk()
            ->assertSee('Museum Negeri Aceh')
            ->assertDontSee('tidak dapat dihubungi');
    }

    public function test_kata_kunci_tanpa_hasil_menampilkan_keterangan_kosong(): void
    {
        $this->fuseki([]);

        $this->get('/katalog?q=zzzzz')
            ->assertOk()
            ->assertSee('Tidak ada museum yang cocok')
            ->assertDontSee('class="museum"', false);
    }

    public function test_filter_tidak_valid_tidak_menjatuhkan_halaman(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/katalog?minYear=abc&chapter=%3Cscript%3E')
            ->assertOk()
            ->assertDontSee('<script>alert', false);
    }

    public function test_query_menyebut_variabel_deskripsi(): void
    {
        // Penjaga langsung terhadap pesan untuk Raymond: tanpa OPTIONAL ini,
        // pencarian "naskah" menghasilkan nol museum padahal ada empat.
        $query = (new CatalogQueries(app(FusekiClient::class)))->catalogQuery(['q' => 'naskah']);

        $this->assertStringContainsString('OPTIONAL { ?museum sdp:description ?deskripsi . }', $query);
    }

    public function test_fuseki_exception_tidak_bocor_ke_pengguna(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => fn () => throw new ConnectionException('mati')]);

        $this->get('/katalog')
            ->assertOk()
            ->assertDontSee('FusekiException')
            ->assertSee('tidak dapat dihubungi');
    }

    public function test_beranda_memakai_kotak_cari_ke_katalog(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/')
            ->assertOk()
            ->assertSee('class="search-box"', false)
            ->assertSee('action="/katalog"', false);
    }

    public function test_navbar_tidak_menautkan_halaman_cari_yang_sudah_dibuang(): void
    {
        $this->fuseki($this->museumBertemaDua());

        $this->get('/katalog')
            ->assertOk()
            ->assertDontSee('href="/cari"', false);
    }
}
