<?php

namespace Tests\Feature;

use EasyRdf\Graph;
use Tests\TestCase;

class MuseumRdfCommandTest extends TestCase
{
    public function test_perintah_menulis_berkas_turtle(): void
    {
        $tujuan = storage_path('framework/testing/museum-uji.ttl');
        @unlink($tujuan);

        $this->artisan('museum:rdf', ['--output' => $tujuan])
            ->assertExitCode(0);

        $this->assertFileExists($tujuan);
        $g = new Graph();
        $g->parse(file_get_contents($tujuan), 'turtle');
        $this->assertGreaterThan(4000, $g->countTriples());

        @unlink($tujuan);
    }

    public function test_ringkasan_menyebut_28_museum(): void
    {
        $tujuan = storage_path('framework/testing/museum-uji2.ttl');
        $this->artisan('museum:rdf', ['--output' => $tujuan])
            ->expectsOutputToContain('28')
            ->assertExitCode(0);
        @unlink($tujuan);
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

    public function test_berkas_museum_hilang_menghasilkan_kode_1_tanpa_stack_trace(): void
    {
        $dataAsli = config('museum.paths.museums');
        $vocabAsli = config('museum.paths.vocabularies');
        $hilang = storage_path('framework/testing/museum-tidak-ada.json');
        @unlink($hilang);

        config(['museum.paths.museums' => $hilang]);

        $this->artisan('museum:rdf', ['--output' => storage_path('framework/testing/y.ttl')])
            ->expectsOutputToContain('Berkas data tidak dapat dibaca')
            ->doesntExpectOutputToContain('Stack trace')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist(storage_path('framework/testing/y.ttl'));

        @unlink(storage_path('framework/testing/y.ttl'));
        config(['museum.paths.museums' => $dataAsli]);
        config(['museum.paths.vocabularies' => $vocabAsli]);
    }
}
