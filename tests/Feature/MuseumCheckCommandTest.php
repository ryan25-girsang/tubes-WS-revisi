<?php

namespace Tests\Feature;

use Tests\TestCase;

class MuseumCheckCommandTest extends TestCase
{
    public function test_data_asli_lolos_dengan_kode_0(): void
    {
        $this->artisan('museum:check')->assertExitCode(0);
    }

    public function test_data_asli_melaporkan_4_perlu_verifikasi(): void
    {
        // Angka dan slug dikunci satu per satu: tanpa ini, mutasi "cetak hanya temuan
        // pertama" atau "warning: 1" tetap lolos karena substring `perlu-verifikasi`
        // sudah muncul dari satu temuan saja.
        $this->artisan('museum:check')
            ->expectsOutputToContain('perlu-verifikasi')
            ->expectsOutputToContain('warning: 4')
            ->expectsOutputToContain('error: 0')
            ->expectsOutputToContain('museum-sisingamangaraja-xii')
            ->expectsOutputToContain('museum-siginjai')
            ->expectsOutputToContain('rumah-pengasingan-bung-karno')
            ->expectsOutputToContain('museum-purbakala-pugung-raharjo')
            ->assertExitCode(0);
    }

    /**
     * Ringkasan `Diperiksa N museum` tidak diuji sama sekali sebelum fix round 1:
     * `$diperiksa = 0`, `count($records) + 1`, dan `"Diperiksa 0 museum"` semuanya lolos.
     */
    public function test_ringkasan_data_asli_mencetak_28_museum_error_0_warning_4(): void
    {
        $this->artisan('museum:check')
            ->expectsOutputToContain('Diperiksa 28 museum')
            ->expectsOutputToContain('error: 0')
            ->expectsOutputToContain('warning: 4')
            ->assertExitCode(0);
    }

    public function test_data_rusak_menghasilkan_kode_1(): void
    {
        $asli = config('museum.paths.museums');
        $sementara = storage_path('framework/testing/museum-rusak.json');

        try {
            $records = json_decode(file_get_contents($asli), true);
            $records[0]['province'] = 'Jawa Barat';
            file_put_contents($sementara, json_encode($records));
            config(['museum.paths.museums' => $sementara]);

            $this->artisan('museum:check')->assertExitCode(1);
        } finally {
            @unlink($sementara);
            config(['museum.paths.museums' => $asli]);
        }
    }

    public function test_ontologi_rusak_menghasilkan_kode_1(): void
    {
        $asli = config('museum.paths.ontology');
        $sementara = storage_path('framework/testing/onto-rusak.ttl');

        try {
            file_put_contents($sementara, <<<'TTL'
                @prefix sdp: <https://museumsumatera.id/ontology#> .
                @prefix owl: <http://www.w3.org/2002/07/owl#> .
                sdp:Museum a owl:Class .
                sdp:hasTheme a owl:ObjectProperty .
                TTL);
            config(['museum.paths.ontology' => $sementara]);

            $this->artisan('museum:check')->assertExitCode(1);
        } finally {
            @unlink($sementara);
            config(['museum.paths.ontology' => $asli]);
        }
    }

    /**
     * `Graph::parseFile()` tidak melempar apa pun saat berkas ontologi hilang: ia
     * hanya memunculkan PHP Warning dan mengembalikan graf kosong, sehingga
     * `OntologyChecker` melaporkan puluhan `kelas-tak-deklarasi` palsu seolah-olah
     * datanya yang salah. Perintah wajib memeriksa berkasnya lebih dulu dan
     * menyebut berkas yang hilang, bukan menuduh data.
     */
    public function test_ontologi_hilang_melaporkan_berkasnya_bukan_63_temuan_palsu(): void
    {
        $asli = config('museum.paths.ontology');
        $hilang = storage_path('framework/testing/onto-tidak-ada.ttl');

        try {
            @unlink($hilang);
            config(['museum.paths.ontology' => $hilang]);

            $this->artisan('museum:check')
                ->expectsOutputToContain('Berkas ontologi tidak ditemukan')
                ->expectsOutputToContain($hilang)
                ->doesntExpectOutputToContain('kelas-tak-deklarasi')
                ->assertExitCode(1);
        } finally {
            @unlink($hilang);
            config(['museum.paths.ontology' => $asli]);
        }
    }

    /**
     * Fixture "ontologi terpotong" di atas adalah Turtle yang **sah secara sintaks**,
     * jadi ia lolos parser dan baru gagal di `OntologyChecker` (63 temuan). Galat
     * sintaks sungguhan harus ditangkap juga: `EasyRdf\Parser\Exception` bukan
     * `RuntimeException`, jadi tanpa `catch (\EasyRdf\Exception)` perintah melempar
     * exception dan test ini gagal.
     */
    public function test_ontologi_sintaks_rusak_menghasilkan_kode_1_tanpa_stack_trace(): void
    {
        $asli = config('museum.paths.ontology');
        $sementara = storage_path('framework/testing/onto-sintaks-rusak.ttl');

        try {
            file_put_contents($sementara, "@prefix sdp: <https://museumsumatera.id/ontology#> .\nsdp:a sdp:b ;;; .\n");
            config(['museum.paths.ontology' => $sementara]);

            $this->artisan('museum:check')
                ->expectsOutputToContain('Berkas ontologi tidak dapat dibaca')
                ->doesntExpectOutputToContain('kelas-tak-deklarasi')
                ->assertExitCode(1);
        } finally {
            @unlink($sementara);
            config(['museum.paths.ontology' => $asli]);
        }
    }

    /**
     * JSON rusak harus menjadi temuan `level=error` berpesan Indonesia dengan exit 1,
     * bukan exception dengan stack trace. Pesannya berasal dari `bacaJson()` supaya
     * identik dengan `museum:rdf`.
     */
    public function test_json_rusak_menghasilkan_kode_1_tanpa_stack_trace(): void
    {
        $asli = config('museum.paths.museums');
        $sementara = storage_path('framework/testing/museum-json-rusak.json');

        try {
            file_put_contents($sementara, '{"a": [1,2,');
            config(['museum.paths.museums' => $sementara]);

            $this->artisan('museum:check')
                ->expectsOutputToContain('JSON tidak valid')
                ->assertExitCode(1);
        } finally {
            @unlink($sementara);
            config(['museum.paths.museums' => $asli]);
        }
    }

    /**
     * `MuseumValidator::validateText()` mengetik `array $record`, jadi satu record
     * skalar membuat PHP melempar `TypeError` — bukan `InvalidArgumentException` —
     * dan perintah crash dengan stack trace sebelum `fromRecords()->build()` menolaknya.
     * Bentuk record harus diperiksa sebelum validator dipanggil.
     */
    public function test_record_bukan_array_menghasilkan_kode_1_tanpa_stack_trace(): void
    {
        $asli = config('museum.paths.museums');
        $sementara = storage_path('framework/testing/museum-record-bukan-array.json');

        $varian = [
            'string' => ['bukan-array', ['slug' => 'ok']],
            'null' => [null, null],
        ];

        try {
            foreach ($varian as $nama => $isi) {
                file_put_contents($sementara, json_encode($isi));
                config(['museum.paths.museums' => $sementara]);

                $this->artisan('museum:check')
                    ->expectsOutputToContain('bukan array')
                    ->doesntExpectOutputToContain('TypeError')
                    ->doesntExpectOutputToContain('Stack trace')
                    ->assertExitCode(1);
            }
        } finally {
            @unlink($sementara);
            config(['museum.paths.museums' => $asli]);
        }
    }

    /**
     * Mengunci `catch (\InvalidArgumentException)` di sekitar `build()`: validator
     * hanya melaporkan `slug duplikat` sebagai temuan, sedangkan pembangun graf
     * melempar `InvalidArgumentException`. Bila catch-nya salah tipe, exception
     * lolos ke test dan test gagal.
     */
    public function test_slug_duplikat_menghasilkan_kode_1_dengan_pesan_data_museum_tidak_valid(): void
    {
        $asli = config('museum.paths.museums');
        $sementara = storage_path('framework/testing/museum-slug-duplikat.json');

        try {
            $records = json_decode(file_get_contents($asli), true);
            $records[1]['slug'] = $records[0]['slug'];
            file_put_contents($sementara, json_encode($records));
            config(['museum.paths.museums' => $sementara]);

            $this->artisan('museum:check')
                ->expectsOutputToContain('Data museum tidak valid')
                ->expectsOutputToContain('slug museum duplikat')
                ->assertExitCode(1);
        } finally {
            @unlink($sementara);
            config(['museum.paths.museums' => $asli]);
        }
    }
}
