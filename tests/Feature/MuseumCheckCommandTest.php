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
        $this->artisan('museum:check')
            ->expectsOutputToContain('perlu-verifikasi')
            ->assertExitCode(0);
    }

    public function test_data_rusak_menghasilkan_kode_1(): void
    {
        $asli = config('museum.paths.museums');
        $records = json_decode(file_get_contents($asli), true);
        $records[0]['province'] = 'Jawa Barat';
        $sementara = storage_path('framework/testing/museum-rusak.json');
        file_put_contents($sementara, json_encode($records));
        config(['museum.paths.museums' => $sementara]);

        $this->artisan('museum:check')->assertExitCode(1);

        @unlink($sementara);
        config(['museum.paths.museums' => $asli]);
    }

    public function test_ontologi_rusak_menghasilkan_kode_1(): void
    {
        $asli = config('museum.paths.ontology');
        $sementara = storage_path('framework/testing/onto-rusak.ttl');
        file_put_contents($sementara, <<<'TTL'
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:Museum a owl:Class .
            sdp:hasTheme a owl:ObjectProperty .
            TTL);
        config(['museum.paths.ontology' => $sementara]);

        $this->artisan('museum:check')->assertExitCode(1);

        @unlink($sementara);
        config(['museum.paths.ontology' => $asli]);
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
        @unlink($hilang);
        config(['museum.paths.ontology' => $hilang]);

        $this->artisan('museum:check')
            ->expectsOutputToContain('Berkas ontologi tidak ditemukan')
            ->expectsOutputToContain($hilang)
            ->doesntExpectOutputToContain('kelas-tak-deklarasi')
            ->assertExitCode(1);

        config(['museum.paths.ontology' => $asli]);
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
        file_put_contents($sementara, "@prefix sdp: <https://museumsumatera.id/ontology#> .\nsdp:a sdp:b ;;; .\n");
        config(['museum.paths.ontology' => $sementara]);

        $this->artisan('museum:check')
            ->expectsOutputToContain('Berkas ontologi tidak dapat dibaca')
            ->doesntExpectOutputToContain('kelas-tak-deklarasi')
            ->assertExitCode(1);

        @unlink($sementara);
        config(['museum.paths.ontology' => $asli]);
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
        file_put_contents($sementara, '{"a": [1,2,');
        config(['museum.paths.museums' => $sementara]);

        $this->artisan('museum:check')
            ->expectsOutputToContain('JSON tidak valid')
            ->assertExitCode(1);

        @unlink($sementara);
        config(['museum.paths.museums' => $asli]);
    }
}
