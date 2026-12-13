<?php

namespace Tests\Feature;

use App\Semantic\Nl2Sparql;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Nl2SparqlTest extends TestCase
{
    private Nl2Sparql $nl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nl = new Nl2Sparql();
    }

    private function jawab(string $pertanyaan, array $baris): array
    {
        return $this->nl->jawab($pertanyaan, fn(string $q): array => $baris);
    }

    public static function polaProvider(): array
    {
        return [
            'museum di provinsi' => ['museum di Aceh', 1],
            'museum di provinsi dengan awalan' => ['museum di provinsi Aceh', 1],
            'museum tema' => ['museum tema etnografi', 2],
            'museum bertema' => ['museum bertema arkeologi', 2],
            'jumlah per provinsi' => ['jumlah museum per provinsi', 3],
            'jumlah tiap provinsi' => ['jumlah museum tiap provinsi', 3],
            'provinsi terbanyak' => ['provinsi dengan museum terbanyak', 4],
            'tahun berdiri' => ['kapan Museum Negeri Aceh berdiri', 5],
            'tahun didirikan' => ['kapan Museum Negeri Aceh didirikan', 5],
            'tahun diresmikan' => ['kapan Museum Siginjai diresmikan', 5],
            'museum terkait' => ['museum yang terkait dengan Museum Negeri Jambi', 6],
            'museum terkait tanpa dengan' => ['museum terkait Museum Negeri Jambi', 6],
        ];
    }

    #[Test]
    #[DataProvider('polaProvider')]
    public function pertanyaan_dikenali_sebagai_pola_yang_benar(string $pertanyaan, int $pola): void
    {
        $intent = $this->nl->bacaIntent($pertanyaan);

        $this->assertNotNull($intent, "pertanyaan '{$pertanyaan}' tidak dikenali");
        $this->assertSame($pola, $intent['pola']);
    }

    public static function bukanPolaProvider(): array
    {
        return [
            'di luar domain' => ['siapa presiden pertama Indonesia'],
            'sapaan' => ['halo'],
            'tanpa kata museum' => ['apa itu arkeologi'],
            'tanpa penanda waktu' => ['Museum Negeri Aceh'],
            'provinsi tanpa museum' => ['provinsi mana yang terluas'],
        ];
    }

    #[Test]
    #[DataProvider('bukanPolaProvider')]
    public function pertanyaan_di_luar_enam_pola_ditolak(string $pertanyaan): void
    {
        $this->assertNull($this->nl->bacaIntent($pertanyaan));

        $hasil = $this->jawab($pertanyaan, []);

        $this->assertNull($hasil['pola']);
        $this->assertFalse($hasil['lolos']);
        $this->assertSame('', $hasil['query']);
        $this->assertStringContainsString('belum dikenali', $hasil['jawaban']);
        $this->assertStringContainsString('museum di <nama provinsi>', $hasil['jawaban']);
    }

    public static function filterTahunProvider(): array
    {
        return [
            'berdiri tahun' => ['museum yang berdiri tahun 1983'],
            'berdiri diatas tahun' => ['museum yang berdiri diatas tahun 1051'],
            'didirikan pada tahun' => ['museum yang didirikan pada tahun 1981'],
            'diresmikan tahun' => ['museum yang diresmikan tahun 1988'],
            'berdiri angka langsung' => ['museum berdiri 1983'],
        ];
    }

    #[Test]
    #[DataProvider('filterTahunProvider')]
    public function filter_tahun_berdiri_tidak_disalahartikan_sebagai_nama_museum(string $pertanyaan): void
    {
        $this->assertNull($this->nl->bacaIntent($pertanyaan));

        $hasil = $this->jawab($pertanyaan, []);

        $this->assertNull($hasil['pola']);
        $this->assertFalse($hasil['lolos']);
        $this->assertSame('', $hasil['query']);
        $this->assertStringContainsString('tahun berdiri', $hasil['jawaban']);
        $this->assertStringContainsString('belum didukung', $hasil['jawaban']);
        $this->assertStringNotContainsString('Tidak ditemukan di graf.', $hasil['jawaban']);
    }

    #[Test]
    public function pertanyaan_tahun_berdiri_dengan_nama_museum_tetap_pola_lima(): void
    {
        $intent = $this->nl->bacaIntent('tahun berapa Museum Cut Nyak Dhien berdiri');

        $this->assertNotNull($intent);
        $this->assertSame(5, $intent['pola']);
        $this->assertStringContainsString('Museum Cut Nyak Dhien', $intent['kata']);
    }

    public static function singkatanProvider(): array
    {
        return [
            'thn brp' => ['thn brp Museum Cut Nyak Dhien berdiri'],
            'kpn' => ['kpn Museum Cut Nyak Dhien berdiri'],
            'thn saja' => ['thn Museum Cut Nyak Dhien berdiri'],
            'yg dgn' => ['museum yg terkait dgn Museum Negeri Jambi'],
        ];
    }

    #[Test]
    #[DataProvider('singkatanProvider')]
    public function singkatan_umum_dinormalkan_sebelum_membaca_intent(string $pertanyaan): void
    {
        $intent = $this->nl->bacaIntent($pertanyaan);

        $this->assertNotNull($intent, "singkatan '{$pertanyaan}' tidak dikenali");
    }

    #[Test]
    public function singkatan_tidak_merusak_huruf_besar_nama_museum(): void
    {
        $intent = $this->nl->bacaIntent('thn brp Museum Cut Nyak Dhien berdiri');

        $this->assertNotNull($intent);
        $this->assertSame(5, $intent['pola']);
        $this->assertStringContainsString('Museum Cut Nyak Dhien', $intent['kata']);
    }

    public static function typoKataKunciProvider(): array
    {
        return [
            'musem' => ['musem di Aceh', 1],
            'berdirri' => ['kapan Museum Negeri Aceh berdirri', 5],
            'provnsi' => ['provnsi dengan museum terbanyak', 4],
            'terkait typo' => ['museum yang terkaitt dengan Museum Negeri Jambi', 6],
        ];
    }

    #[Test]
    #[DataProvider('typoKataKunciProvider')]
    public function typo_pada_kata_kunci_tetap_dikenali(string $pertanyaan, int $pola): void
    {
        $intent = $this->nl->bacaIntent($pertanyaan);

        $this->assertNotNull($intent, "typo '{$pertanyaan}' tidak dikenali");
        $this->assertSame($pola, $intent['pola']);
    }

    #[Test]
    public function kata_kunci_pendek_tidak_difuzzykan_sehingga_tidak_salah_cocok(): void
    {
        $this->assertNull($this->nl->bacaIntent('siapa presiden pertama Indonesia'));
    }

    #[Test]
    public function nama_museum_typo_tetap_ditemukan_sebagai_anchor(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/cut-nyak-dhien', 'label' => 'Museum Cut Nyak Dhien'],
            ['iri' => Nl2Sparql::RES . 'museum/negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas(
            'kapan Museum Cut Nak Dhien berdiri',
            fn(): array => $baris,
            'museum',
        );

        $this->assertNotNull($jangkar);
        $this->assertSame('Museum Cut Nyak Dhien', $jangkar['label']);
    }

    #[Test]
    public function anchor_fuzzy_tidak_memilih_entitas_yang_jauh(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas(
            'kapan Museum Negeri Jambi berdiri',
            fn(): array => $baris,
            'museum',
        );

        $this->assertNull($jangkar);
    }

    #[Test]
    public function pertanyaan_kosong_ditangani(): void
    {
        $hasil = $this->jawab('   ', []);

        $this->assertNull($hasil['pola']);
        $this->assertSame('', $hasil['query']);
        $this->assertStringContainsString('Tulis pertanyaan', $hasil['jawaban']);
    }

    #[Test]
    public function slot_diambil_dari_teks_asli_sehingga_huruf_besar_terjaga(): void
    {
        $hasil = $this->jawab('museum di AntahBerantah', []);

        $this->assertSame(1, $hasil['pola']);
        $this->assertStringContainsString('AntahBerantah', $hasil['query']);
        $this->assertStringNotContainsString('antahberantah', $hasil['query']);
    }

    #[Test]
    public function pertanyaan_tidak_dikenal_tetap_dijalankan_dan_dijawab_jujur(): void
    {
        $hasil = $this->jawab('museum di AntahBerantah', []);

        $this->assertTrue($hasil['lolos']);
        $this->assertSame([], $hasil['baris']);
        $this->assertSame('Tidak ditemukan di graf.', $hasil['jawaban']);
    }

    #[Test]
    public function setiap_pola_menghasilkan_query_berlimit_kecil(): void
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
            $hasil = $this->jawab($t, []);

            $this->assertTrue($hasil['lolos'], "query '{$t}' ditolak: " . $hasil['pesan']);
            $this->assertNotSame('', $hasil['query']);
            $this->assertMatchesRegularExpression('/\bLIMIT\s+(\d+)\b/i', $hasil['query']);

            preg_match('/\bLIMIT\s+(\d+)\b/i', $hasil['query'], $m);
            $this->assertLessThanOrEqual(Nl2Sparql::MAX_LIMIT, (int) $m[1]);
            $this->assertStringNotContainsString('LIMIT 500', $hasil['query']);
        }
    }

    #[Test]
    public function query_membaca_label_dan_name_sekaligus(): void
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
            $hasil = $this->jawab($t, []);

            $this->assertStringContainsString('sdp:name', $hasil['query'], "query '{$t}' tidak membaca sdp:name");
            $this->assertStringContainsString('rdfs:label', $hasil['query'], "query '{$t}' tidak membaca rdfs:label");
        }
    }

    #[Test]
    public function pencarian_entitas_memakai_query_berlimit_dan_membaca_dua_predikat_label(): void
    {
        $dipakai = null;

        $baris = [
            ['iri' => Nl2Sparql::RES . 'province/aceh', 'label' => 'Aceh'],
            ['iri' => Nl2Sparql::RES . 'province/sumatera-utara', 'label' => 'Sumatera Utara'],
        ];

        $hasil = $this->nl->jawab('museum di aceh', function (string $q) use (&$dipakai, $baris): array {
            if (str_contains($q, '?iri a sdp:')) {
                $dipakai = $q;

                return $baris;
            }

            return [];
        });

        $this->assertSame(1, $hasil['pola']);
        $this->assertNotNull($dipakai);
        assert(is_string($dipakai));
        $this->assertStringContainsString('LIMIT ' . Nl2Sparql::MAX_LIMIT, $dipakai);
        $this->assertStringContainsString('rdfs:label', $dipakai);
        $this->assertStringContainsString('sdp:name', $dipakai);
        $this->assertStringNotContainsString('LIMIT 500', $dipakai);
    }

    #[Test]
    public function pencarian_entitas_tidak_peka_huruf_besar_kecil(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'province/aceh', 'label' => 'Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas('MUSEUM DI ACEH', fn(): array => $baris, 'provinsi');

        $this->assertNotNull($jangkar);
        $this->assertSame('Aceh', $jangkar['label']);
    }

    #[Test]
    public function typo_transposisi_pada_nama_museum_tetap_ditemukan(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/cut-nyak-dhien', 'label' => 'Museum Cut Nyak Dhien'],
            ['iri' => Nl2Sparql::RES . 'museum/negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas(
            'tahun berapa muesum Cut Nyak Dhien berdiri',
            fn(): array => $baris,
            'museum',
        );

        $this->assertNotNull($jangkar);
        $this->assertSame('Museum Cut Nyak Dhien', $jangkar['label']);
    }

    #[Test]
    public function typo_transposisi_pada_kata_kunci_tetap_dikenali(): void
    {
        $intent = $this->nl->bacaIntent('muesum di Aceh');

        $this->assertNotNull($intent);
        $this->assertSame(1, $intent['pola']);
    }

    #[Test]
    public function typo_transposisi_pada_nama_museum_menghasilkan_jawaban_tahun(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/cut-nyak-dhien', 'label' => 'Museum Cut Nyak Dhien'],
        ];

        $dipakai = null;

        $hasil = $this->nl->jawab('tahun berapa muesum Cut Nyak Dhien berdiri', function (string $q) use (&$dipakai, $baris): array {
            if (str_contains($q, '?iri a sdp:Museum')) {
                return $baris;
            }

            $dipakai = $q;

            return [['nama' => 'Museum Cut Nyak Dhien', 'tahun' => '1983']];
        });

        $this->assertSame(5, $hasil['pola']);
        assert(is_string($dipakai));
        $this->assertStringContainsString('BIND(<' . Nl2Sparql::RES . 'museum/cut-nyak-dhien>', $dipakai);
        $this->assertSame('Museum Cut Nyak Dhien berdiri tahun 1983.', $hasil['jawaban']);
    }

    #[Test]
    public function anchor_fuzzy_tetap_menolak_entitas_yang_jauh_setelah_damerau(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas(
            'kapan Museum Negeri Jambi berdiri',
            fn(): array => $baris,
            'museum',
        );

        $this->assertNull($jangkar);
    }

    #[Test]
    public function kolom_iri_tidak_ditampilkan_dan_tautan_museum_disediakan(): void
    {
        $baris = [
            [
                'terkait' => Nl2Sparql::RES . 'museum/museum-siginjai',
                'nama' => 'Museum Siginjai',
            ],
        ];

        $hasil = $this->nl->jawab('museum yang terkait dengan Museum Negeri Jambi', function (string $q) use ($baris): array {
            if (str_contains($q, '?iri a sdp:Museum')) {
                return [
                    ['iri' => Nl2Sparql::RES . 'museum/museum-negeri-jambi', 'label' => 'Museum Negeri Jambi'],
                ];
            }

            return $baris;
        });

        $this->assertSame(['nama'], $hasil['kolom']);
        $this->assertArrayHasKey('Museum Siginjai', $hasil['tautan']);
        $this->assertSame('museum-siginjai', $hasil['tautan']['Museum Siginjai']);
    }

    #[Test]
    public function tautan_jangkar_tersedia_untuk_pola_tahun_berdiri(): void
    {
        $baris = [
            ['nama' => 'Museum Cut Nyak Dhien', 'tahun' => '1983'],
        ];

        $hasil = $this->nl->jawab('tahun berapa Museum Cut Nyak Dhien berdiri', function (string $q) use ($baris): array {
            if (str_contains($q, '?iri a sdp:Museum')) {
                return [
                    ['iri' => Nl2Sparql::RES . 'museum/cut-nyak-dhien', 'label' => 'Museum Cut Nyak Dhien'],
                ];
            }

            return $baris;
        });

        $this->assertArrayHasKey('Museum Cut Nyak Dhien', $hasil['tautan']);
        $this->assertSame('cut-nyak-dhien', $hasil['tautan']['Museum Cut Nyak Dhien']);
    }

    #[Test]
    public function tautan_kosong_saat_tidak_ada_iri_museum(): void
    {
        $hasil = $this->nl->jawab('museum di AntahBerantah', fn(): array => []);

        $this->assertSame([], $hasil['tautan']);
    }

    #[Test]
    public function provinsi_tidak_ditemukan_membuat_query_memakai_literal_label(): void
    {
        $hasil = $this->jawab('museum di AntahBerantah', []);

        $this->assertStringContainsString('FILTER(LCASE(STR(?provinsi)) = LCASE("AntahBerantah"))', $hasil['query']);
        $this->assertStringNotContainsString('BIND(<', $hasil['query']);
    }

    #[Test]
    public function museum_ditemukan_membuat_query_pola_lima_memakai_iri(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/museum-negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $hasil = $this->nl->jawab('kapan Museum Negeri Aceh berdiri', function (string $q) use ($baris): array {
            if (str_contains($q, '?iri a sdp:')) {
                return $baris;
            }

            return [];
        });

        $this->assertStringContainsString('BIND(<' . Nl2Sparql::RES . 'museum/museum-negeri-aceh> AS ?museum)', $hasil['query']);
    }

    #[Test]
    public function entitas_dengan_label_terpanjang_yang_dipilih(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/aceh', 'label' => 'Aceh'],
            ['iri' => Nl2Sparql::RES . 'museum/museum-negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas('kapan Museum Negeri Aceh berdiri', fn(): array => $baris, 'museum');

        $this->assertNotNull($jangkar);
        $this->assertSame('Museum Negeri Aceh', $jangkar['label']);
        $this->assertStringContainsString('museum-negeri-aceh', $jangkar['iri']);
    }

    #[Test]
    public function iri_entitas_yang_tidak_aman_diabaikan(): void
    {
        $baris = [
            ['iri' => 'https://museumsumatera.id/resource/museum/aceh> . ?s ?p ?o', 'label' => 'Aceh'],
        ];

        $jangkar = $this->nl->cariEntitas('museum di Aceh', fn(): array => $baris, 'provinsi');

        $this->assertNull($jangkar);
    }

    #[Test]
    public function verbalisasi_daftar_museum_menyebut_jumlah_dan_nama(): void
    {
        $baris = [
            ['museum' => Nl2Sparql::RES . 'museum/museum-negeri-aceh', 'nama' => 'Museum Negeri Aceh', 'kota' => 'Banda Aceh', 'provinsi' => 'Aceh'],
            ['museum' => Nl2Sparql::RES . 'museum/museum-tsunami-aceh', 'nama' => 'Museum Tsunami Aceh', 'kota' => 'Banda Aceh', 'provinsi' => 'Aceh'],
        ];

        $hasil = $this->jawab('museum di Aceh', $baris);

        $this->assertSame(1, $hasil['pola']);
        $this->assertSame(
            'Ditemukan 2 museum di provinsi Aceh: Museum Negeri Aceh; Museum Tsunami Aceh.',
            $hasil['jawaban'],
        );
        $this->assertSame(
            [Nl2Sparql::RES . 'museum/museum-negeri-aceh', Nl2Sparql::RES . 'museum/museum-tsunami-aceh'],
            $hasil['sumber'],
        );
    }

    #[Test]
    public function verbalisasi_daftar_museum_membatasi_sepuluh_nama(): void
    {
        $baris = [];
        for ($i = 1; $i <= 13; $i++) {
            $baris[] = ['museum' => Nl2Sparql::RES . 'museum/m' . $i, 'nama' => 'Museum ' . $i];
        }

        $hasil = $this->jawab('museum di Aceh', $baris);

        $this->assertStringContainsString('Ditemukan 13 museum', $hasil['jawaban']);
        $this->assertStringContainsString('dan 3 lainnya.', $hasil['jawaban']);
        $this->assertStringContainsString('Museum 10', $hasil['jawaban']);
        $this->assertStringNotContainsString('Museum 11', $hasil['jawaban']);
    }

    #[Test]
    public function verbalisasi_jumlah_per_provinsi_menjumlahkan_total(): void
    {
        $baris = [
            ['provinsi' => 'Aceh', 'jumlah' => '4'],
            ['provinsi' => 'Sumatera Utara', 'jumlah' => '5'],
        ];

        $hasil = $this->jawab('jumlah museum per provinsi', $baris);

        $this->assertSame(
            'Jumlah museum per provinsi (2 provinsi, total 9 museum): Aceh 4; Sumatera Utara 5.',
            $hasil['jawaban'],
        );
    }

    #[Test]
    public function verbalisasi_provinsi_terbanyak(): void
    {
        $baris = [['provinsi' => 'Sumatera Utara', 'jumlah' => '5']];

        $hasil = $this->jawab('provinsi dengan museum terbanyak', $baris);

        $this->assertSame(
            'Provinsi dengan museum terbanyak: Sumatera Utara dengan 5 museum.',
            $hasil['jawaban'],
        );
    }

    #[Test]
    public function verbalisasi_tahun_berdiri(): void
    {
        $baris = [['nama' => 'Museum Negeri Aceh', 'tahun' => '1915']];

        $hasil = $this->jawab('kapan Museum Negeri Aceh berdiri', $baris);

        $this->assertSame('Museum Negeri Aceh berdiri tahun 1915.', $hasil['jawaban']);
    }

    #[Test]
    public function verbalisasi_tahun_berdiri_mengakui_tahun_yang_tidak_tercatat(): void
    {
        $baris = [['nama' => 'Museum Sisingamangaraja XII', 'tahun' => null]];

        $hasil = $this->jawab('kapan Museum Sisingamangaraja XII berdiri', $baris);

        $this->assertStringContainsString('tidak tercatat di graf', $hasil['jawaban']);
    }

    #[Test]
    public function verbalisasi_museum_terkait(): void
    {
        $entitas = [
            ['iri' => Nl2Sparql::RES . 'museum/museum-negeri-jambi', 'label' => 'Museum Negeri Jambi'],
        ];

        $baris = [
            ['terkait' => Nl2Sparql::RES . 'museum/museum-siginjai', 'nama' => 'Museum Siginjai'],
        ];

        $hasil = $this->nl->jawab('museum yang terkait dengan Museum Negeri Jambi', function (string $q) use ($entitas, $baris): array {
            if (str_contains($q, '?iri a sdp:')) {
                return $entitas;
            }

            return $baris;
        });

        $this->assertSame(
            'Museum yang terkait dengan Museum Negeri Jambi (relasi eksplisit): Museum Siginjai.',
            $hasil['jawaban'],
        );
        $this->assertSame([Nl2Sparql::RES . 'museum/museum-siginjai'], $hasil['sumber']);
    }

    #[Test]
    public function museum_terkait_tanpa_relasi_dijawab_jujur(): void
    {
        $baris = [
            ['iri' => Nl2Sparql::RES . 'museum/museum-negeri-aceh', 'label' => 'Museum Negeri Aceh'],
        ];

        $hasil = $this->nl->jawab('museum yang terkait dengan Museum Negeri Aceh', function (string $q) use ($baris): array {
            if (str_contains($q, '?iri a sdp:')) {
                return $baris;
            }

            return [];
        });

        $this->assertSame(6, $hasil['pola']);
        $this->assertSame([], $hasil['baris']);
        $this->assertStringContainsString('Relasi eksplisit untuk Museum Negeri Aceh tidak ada di graf', $hasil['jawaban']);
        $this->assertStringContainsString('Museum Negeri Jambi dan Museum Siginjai', $hasil['jawaban']);
    }

    #[Test]
    public function kolom_hasil_mengikuti_kunci_baris(): void
    {
        $baris = [['nama' => 'Museum Negeri Aceh', 'tahun' => '1915']];

        $hasil = $this->jawab('kapan Museum Negeri Aceh berdiri', $baris);

        $this->assertSame(['nama', 'tahun'], $hasil['kolom']);
    }

    #[Test]
    public function guard_menolak_query_tanpa_limit(): void
    {
        $cek = $this->nl->periksa('SELECT ?s WHERE { ?s ?p ?o }');

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('wajib LIMIT', $cek['pesan']);
    }

    #[Test]
    public function guard_menolak_limit_melebihi_batas(): void
    {
        $cek = $this->nl->periksa('SELECT ?s WHERE { ?s ?p ?o } LIMIT 500');

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('melebihi batas', $cek['pesan']);
    }

    public static function queryTerlarangProvider(): array
    {
        return [
            'delete' => ['DELETE WHERE { ?s ?p ?o } LIMIT 10'],
            'insert data' => ['INSERT DATA { <https://a> <https://b> <https://c> }'],
            'drop' => ['DROP GRAPH <https://x>'],
            'clear' => ['CLEAR DEFAULT LIMIT 10'],
            'load' => ['LOAD <https://x> LIMIT 10'],
            'construct' => ['CONSTRUCT { ?s ?p ?o } WHERE { ?s ?p ?o } LIMIT 10'],
            'describe' => ['DESCRIBE <https://museumsumatera.id/resource/museum/museum-negeri-aceh>'],
            'select dengan sisipan delete' => ['SELECT ?s WHERE { ?s ?p ?o } LIMIT 10 DELETE WHERE { ?s ?p ?o }'],
        ];
    }

    #[Test]
    #[DataProvider('queryTerlarangProvider')]
    public function guard_hanya_mengizinkan_select(string $query): void
    {
        $cek = $this->nl->periksa($query);

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('hanya SELECT', $cek['pesan']);
    }

    #[Test]
    public function guard_menolak_kurung_kurawal_tidak_seimbang(): void
    {
        $cek = $this->nl->periksa('SELECT ?s WHERE { ?s ?p ?o LIMIT 10');

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('tidak seimbang', $cek['pesan']);
    }

    #[Test]
    public function guard_menolak_query_kosong(): void
    {
        $cek = $this->nl->periksa('   ');

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('query kosong', $cek['pesan']);
    }

    #[Test]
    public function guard_menolak_iri_sdp_yang_tidak_ada_di_ontologi(): void
    {
        $cek = $this->nl->periksa(
            "PREFIX sdp: <https://museumsumatera.id/ontology#>\nSELECT ?s WHERE { ?s sdp:namaLengkap ?o } LIMIT 10"
        );

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('sdp:namaLengkap', $cek['pesan']);
    }

    #[Test]
    public function guard_menolak_iri_lengkap_yang_tidak_ada_di_ontologi(): void
    {
        $cek = $this->nl->periksa(
            "PREFIX sdp: <https://museumsumatera.id/ontology#>\nSELECT ?s WHERE { ?s <https://museumsumatera.id/ontology#karangan> ?o } LIMIT 10"
        );

        $this->assertFalse($cek['lolos']);
        $this->assertStringContainsString('karangan', $cek['pesan']);
    }

    #[Test]
    public function guard_meloloskan_iri_yang_ada_di_ontologi(): void
    {
        $cek = $this->nl->periksa(
            "PREFIX sdp: <https://museumsumatera.id/ontology#>\n"
                . "SELECT ?s WHERE { ?s a sdp:Museum ; sdp:name ?n ; sdp:openingHours ?h ; sdp:governingBody ?g } LIMIT 10"
        );

        $this->assertTrue($cek['lolos'], $cek['pesan']);
    }

    #[Test]
    public function guard_meloloskan_query_hasil_rancangan_sendiri(): void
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
            $cek = $this->nl->periksa($this->nl->rakitQuery($this->nl->bacaIntent($t), null));
            $this->assertTrue($cek['lolos'], "query '{$t}' ditolak: " . $cek['pesan']);
        }
    }

    #[Test]
    public function literal_berbahaya_dibersihkan_dari_query(): void
    {
        $hasil = $this->jawab('museum di Aceh" } UNION { ?s ?p ?o } #', []);

        $this->assertStringNotContainsString('UNION { ?s ?p ?o } #', $hasil['query']);
        $this->assertStringNotContainsString('" }', $hasil['query']);
    }
}