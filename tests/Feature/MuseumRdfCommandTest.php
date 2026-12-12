<?php

namespace Tests\Feature;

use EasyRdf\Graph;
use Tests\TestCase;

class MuseumRdfCommandTest extends TestCase
{
    /**
     * Angka ringkasan yang harus dicetak perintah, dalam urutan baris tabel.
     *
     * @var array<int, array{0: string, 1: int}>
     */
    private const RINGKASAN = [
        ['Museum', 28],
        ['Provinsi', 10],
        ['Tema', 6],
        ['Bab', 7],
        ['Pameran', 114],
        ['Foto', 75],
        ['Sumber', 77],
        ['Fasilitas', 4],
        ['Triple', 4362],
    ];

    /**
     * Bersihkan sisa jalannya test sebelumnya (berkas maupun direktori), supaya test
     * yang sengaja membuat direktori di path keluaran tetap bisa dijalankan berulang.
     */
    private function bersihkan(string ...$jalur): void
    {
        foreach ($jalur as $satu) {
            if (is_dir($satu)) {
                foreach (glob($satu.'/*') ?: [] as $isi) {
                    is_dir($isi) ? $this->bersihkan($isi) : @unlink($isi);
                }

                @rmdir($satu);
            } else {
                @unlink($satu);
            }
        }
    }

    public function test_perintah_menulis_berkas_turtle(): void
    {
        $tujuan = storage_path('framework/testing/museum-uji.ttl');
        @unlink($tujuan);

        $this->artisan('museum:rdf', ['--output' => $tujuan])
            ->assertExitCode(0);

        $this->assertFileExists($tujuan);
        $g = new Graph;
        $g->parse(file_get_contents($tujuan), 'turtle');
        $this->assertGreaterThan(4000, $g->countTriples());

        @unlink($tujuan);
    }

    /**
     * `expectsOutputToContain('28')` terlalu lemah: substring itu juga cocok dengan
     * `128`, `280`, atau angka lain di mana pun. `expectsTable()` membandingkan baris
     * tabel lengkap, jadi angka museum yang berubah pasti menggagalkan test ini.
     */
    public function test_ringkasan_menyebut_28_museum(): void
    {
        $tujuan = storage_path('framework/testing/museum-uji2.ttl');
        @unlink($tujuan);

        $this->artisan('museum:rdf', ['--output' => $tujuan])
            ->expectsTable(['Bagian', 'Jumlah'], self::RINGKASAN)
            ->assertExitCode(0);

        @unlink($tujuan);
    }

    /**
     * Jalur keluaran default (`config('museum.paths.turtle')`) diuji di sini: tanpa
     * `--output`, berkas harus ditulis ke path config. Config selalu di-override ke
     * path sementara supaya test tidak pernah menimpa `data/museum-sumatera.ttl`.
     */
    public function test_tanpa_output_menulis_ke_path_config_turtle(): void
    {
        $tujuan = storage_path('framework/testing/museum-default.ttl');
        @unlink($tujuan);

        config(['museum.paths.turtle' => $tujuan]);

        $this->artisan('museum:rdf')
            ->expectsOutputToContain($tujuan)
            ->assertExitCode(0);

        $this->assertFileExists($tujuan);
        $g = new Graph;
        $g->parse(file_get_contents($tujuan), 'turtle');
        $this->assertSame(4362, $g->countTriples());

        @unlink($tujuan);
    }

    /**
     * `--output` yang diberikan tetapi kosong adalah galat, bukan "tidak diberikan".
     * Sebelum diperbaiki, `--output=""` diam-diam menimpa `config('museum.paths.turtle')`.
     */
    public function test_output_kosong_ditolak_tanpa_menulis_berkas(): void
    {
        $tujuanDefault = storage_path('framework/testing/museum-default-terlindungi.ttl');
        @unlink($tujuanDefault);
        file_put_contents($tujuanDefault, 'ISI LAMA');
        config(['museum.paths.turtle' => $tujuanDefault]);

        foreach (['', '   '] as $kosong) {
            $this->artisan('museum:rdf', ['--output' => $kosong])
                ->expectsOutputToContain('--output')
                ->assertExitCode(1);
        }

        $this->assertSame('ISI LAMA', file_get_contents($tujuanDefault));
        $this->assertFileDoesNotExist($tujuanDefault.'.tmp');

        @unlink($tujuanDefault);
    }

    /**
     * Path config yang kosong harus dilaporkan sebagai "belum dikonfigurasi", bukan
     * "Berkas tidak ditemukan: " dengan nama berkas kosong.
     */
    public function test_path_config_kosong_melaporkan_kunci_config(): void
    {
        $dataAsli = config('museum.paths.museums');
        config(['museum.paths.museums' => '']);

        $this->artisan('museum:rdf', ['--output' => storage_path('framework/testing/z.ttl')])
            ->expectsOutputToContain('museum.paths.museums')
            ->expectsOutputToContain('belum dikonfigurasi')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(storage_path('framework/testing/z.ttl'));

        config(['museum.paths.museums' => $dataAsli]);
    }

    /**
     * Bila berkas sementara tidak bisa dibuat, perintah gagal dan berkas tujuan tidak
     * dibuat sama sekali. Test ini menggagalkan implementasi `@file_put_contents()`
     * langsung ke tujuan, karena versi itu justru berhasil (exit 0) dan menulis berkas.
     */
    public function test_berkas_sementara_terhalang_tidak_menulis_berkas_tujuan(): void
    {
        $tujuan = storage_path('framework/testing/museum-tmp-terhalang.ttl');
        $sementara = $tujuan.'.tmp';
        $this->bersihkan($tujuan, $sementara);
        mkdir($sementara);

        $this->artisan('museum:rdf', ['--output' => $tujuan])
            ->expectsOutputToContain('tidak dapat ditulis')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist($tujuan);

        rmdir($sementara);
        @unlink($tujuan);
    }

    /**
     * Kegagalan `rename()` tidak boleh menyentuh berkas tujuan lama dan tidak boleh
     * meninggalkan berkas sementara. Tujuan dibuat sebagai direktori berisi berkas
     * penanda supaya `rename()` gagal di semua platform.
     */
    public function test_penulisan_gagal_tidak_menimpa_tujuan_lama(): void
    {
        $tujuan = storage_path('framework/testing/museum-tujuan-direktori');
        $this->bersihkan($tujuan, $tujuan.'.tmp');
        mkdir($tujuan);
        file_put_contents($tujuan.'/lama.txt', 'ISI LAMA');

        $this->artisan('museum:rdf', ['--output' => $tujuan])
            ->expectsOutputToContain('tidak dapat dipindahkan ke tujuan')
            ->assertExitCode(1);

        $this->assertSame('ISI LAMA', file_get_contents($tujuan.'/lama.txt'));
        $this->assertFileDoesNotExist($tujuan.'.tmp');

        unlink($tujuan.'/lama.txt');
        rmdir($tujuan);
    }

    public function test_slug_duplikat_menghasilkan_kode_1(): void
    {
        $dataAsli = config('museum.paths.museums');
        $vocabAsli = config('museum.paths.vocabularies');

        $records = json_decode(file_get_contents($dataAsli), true);
        $records[] = $records[0];

        $sementara = storage_path('framework/testing/museum-duplikat.json');
        file_put_contents($sementara, json_encode($records));

        config(['museum.paths.museums' => $sementara]);

        $this->artisan('museum:rdf', ['--output' => storage_path('framework/testing/x.ttl')])
            ->assertExitCode(1);

        @unlink($sementara);
        @unlink(storage_path('framework/testing/x.ttl'));
        config(['museum.paths.museums' => $dataAsli]);
        config(['museum.paths.vocabularies' => $vocabAsli]);
    }

    /**
     * Perintah harus menangani galatnya sendiri: exit 1 plus pesan Indonesia.
     *
     * Assertion lama `doesntExpectOutputToContain('Stack trace')` tidak dipertahankan
     * karena de facto tidak bisa gagal: harness `PendingCommand` menjalankan Artisan
     * dengan `setCatchExceptions(false)`, sehingga exception tak tertangkap membuat
     * test error, bukan mencetak trace. Yang benar-benar dikunci adalah exit code 1,
     * pesan Indonesia, dan nama berkas yang hilang ikut disebut.
     */
    public function test_berkas_museum_hilang_menghasilkan_kode_1_tanpa_stack_trace(): void
    {
        $dataAsli = config('museum.paths.museums');
        $vocabAsli = config('museum.paths.vocabularies');
        $hilang = storage_path('framework/testing/museum-tidak-ada.json');
        @unlink($hilang);

        config(['museum.paths.museums' => $hilang]);

        $this->artisan('museum:rdf', ['--output' => storage_path('framework/testing/y.ttl')])
            ->expectsOutputToContain('Berkas data tidak dapat dibaca')
            ->expectsOutputToContain($hilang)
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(storage_path('framework/testing/y.ttl'));

        @unlink(storage_path('framework/testing/y.ttl'));
        config(['museum.paths.museums' => $dataAsli]);
        config(['museum.paths.vocabularies' => $vocabAsli]);
    }
}
