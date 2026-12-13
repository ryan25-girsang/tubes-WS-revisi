<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchPageTest extends TestCase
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
     * @param  array<int, array{0: string, 1: string}>  $saran
     * @param  array<int, array{museum: string, jenis: string, teks: string}>  $alasan
     */
    private function fuseki(array $baris, array $saran = [], array $alasan = []): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('fuseki.test/*')
            ->push($this->jawabBindings($baris, ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'foto', 'verifikasi']))
            ->push($this->jawabBindings([], ['jenis', 'nilai']))
            ->push($this->jawabBindings(
                array_map(fn (array $s): array => ['nilai' => $s[1]], $saran),
                ['nilai'],
            ))
            ->push($this->jawabBindings($alasan, ['museum', 'jenis', 'teks']))
            ->whenEmpty(Http::response(['head' => ['vars' => []], 'results' => ['bindings' => []]]));
    }

    /**
     * @param  array<int, array<string, string|null>>  $rows
     * @param  array<int, string>  $vars
     * @return array{head: array{vars: array<int, string>}, results: array{bindings: array<int, array<string, array{type: string, value: string}>>}}
     */
    private function jawabBindings(array $rows, array $vars): array
    {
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
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function satuMuseum(): array
    {
        return [[
            'museum' => 'https://museumsumatera.id/resource/museum/museum-negeri-aceh',
            'nama' => 'Museum Negeri Aceh',
            'kota' => 'Banda Aceh',
            'provinsi' => 'Aceh',
            'tema' => 'Etnografi',
            'era' => 'Kolonial',
            'tahun' => '1915',
            'foto' => '/images/museums/museum-negeri-aceh/1.jpg',
            'verifikasi' => 'terverifikasi',
        ]];
    }

    public function test_halaman_cari_tampil_dengan_kotak_cari(): void
    {
        $this->fuseki([]);

        $this->get('/cari')
            ->assertOk()
            ->assertSee('class="search-box"', false)
            ->assertSee('action="/cari"', false);
    }

    public function test_hasil_pencarian_ditampilkan(): void
    {
        $this->fuseki($this->satuMuseum());

        $this->get('/cari?q=aceh')
            ->assertOk()
            ->assertSee('Museum Negeri Aceh')
            ->assertSee('1 museum');
    }

    public function test_kata_kunci_diteruskan_ke_query_beserta_deskripsi(): void
    {
        $this->fuseki($this->satuMuseum());

        $this->get('/cari?q=naskah')->assertOk();

        Http::assertSent(function ($request): bool {
            $query = $request->data()['query'] ?? '';

            return str_contains($query, 'CONTAINS(LCASE(STR(?nama)), "naskah")')
                && str_contains($query, '?museum sdp:description ?deskripsi');
        });
    }

    public function test_teks_yang_cocok_disorot_dengan_mark(): void
    {
        $this->fuseki($this->satuMuseum());

        $this->get('/cari?q=aceh')
            ->assertOk()
            ->assertSee('<mark>Aceh</mark>', false);
    }

    public function test_kata_kunci_html_tidak_dicetak_mentah(): void
    {
        $this->fuseki($this->satuMuseum());

        $this->get('/cari?q=%3Cscript%3Ealert(1)%3C%2Fscript%3E')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_saran_muncul_saat_kata_kunci_kosong(): void
    {
        $this->fuseki([], [['nilai', 'Etnografi'], ['nilai', 'Aceh']]);

        $this->get('/cari')
            ->assertOk()
            ->assertSee('Coba kata kunci')
            ->assertSee('Etnografi')
            ->assertSee('Aceh');
    }

    public function test_hasil_nol_menampilkan_saran_dan_keterangan(): void
    {
        $this->fuseki([], [['nilai', 'Etnografi']]);

        $this->get('/cari?q=zzzzz')
            ->assertOk()
            ->assertSee('Tidak ada museum yang cocok')
            ->assertSee('Mungkin maksud Anda');
    }

    public function test_fuseki_mati_menampilkan_pemberitahuan_bukan_galat(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => fn () => throw new ConnectionException('mati')]);

        $this->get('/cari?q=aceh')
            ->assertOk()
            ->assertSee('tidak dapat dihubungi')
            ->assertDontSee('FusekiException');
    }

    public function test_navbar_punya_tautan_cari(): void
    {
        $this->fuseki([]);

        $this->get('/cari')
            ->assertOk()
            ->assertSee('href="/cari"', false);
    }

    public function test_alasan_cocok_ditampilkan_pada_kartu(): void
    {
        $this->fuseki($this->satuMuseum(), [], [
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-negeri-aceh',
                'jenis' => 'benda pameran', 'teks' => 'Lonceng Cakra Donya'],
        ]);

        $this->get('/cari?q=lonceng')
            ->assertOk()
            ->assertSee('cocok pada')
            ->assertSee('benda pameran')
            ->assertSeeText('Lonceng Cakra Donya');
    }

    public function test_alasan_kata_kunci_disorot(): void
    {
        $this->fuseki($this->satuMuseum(), [], [
            ['museum' => 'https://museumsumatera.id/resource/museum/museum-negeri-aceh',
                'jenis' => 'benda pameran', 'teks' => 'Lonceng Cakra Donya'],
        ]);

        $this->get('/cari?q=lonceng')
            ->assertOk()
            ->assertSee('<mark>Lonceng</mark>', false);
    }

    public function test_fuseki_mati_saat_alasan_tidak_menjatuhkan_halaman(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence('fuseki.test/*')
            ->push($this->jawabBindings($this->satuMuseum(), ['museum', 'nama', 'kota', 'provinsi', 'tema', 'era', 'tahun', 'foto', 'verifikasi']))
            ->push($this->jawabBindings([], ['jenis', 'nilai']))
            ->push($this->jawabBindings([], ['nilai']))
            ->pushFailedConnection('mati');

        $this->get('/cari?q=aceh')
            ->assertOk()
            ->assertSee('Museum Negeri Aceh')
            ->assertDontSee('FusekiException');
    }
}
