<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Stream wrapper yang menipu `is_file()`/`is_readable()` (keduanya `true`) tetapi
 * menggagalkan pembacaan (`file_get_contents()` → `false`).
 *
 * Dipakai untuk menguji penjaga `=== false` pada pembacaan berkas secara terpisah
 * dari pemeriksaan keberadaan berkas: tanpa wrapper ini, `chmod()` tidak berpengaruh
 * di Windows dan cabang tersebut tidak bisa dijangkau dari test.
 */
class BerkasTakTerbaca
{
    /** @var resource|null */
    public $context;

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return [
            'dev' => 0,
            'ino' => 0,
            'mode' => 0100644,
            'nlink' => 1,
            'uid' => 0,
            'gid' => 0,
            'rdev' => 0,
            'size' => 10,
            'atime' => time(),
            'mtime' => time(),
            'ctime' => time(),
            'blksize' => -1,
            'blocks' => -1,
        ];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return false;
    }
}

class MuseumUploadCommandTest extends TestCase
{
    /**
     * Semua endpoint diarahkan ke `fuseki.test`.
     *
     * Tanpa ini, `config('museum.fuseki.*')` default menunjuk `http://localhost:3030/...`
     * dan Fuseki itu hidup dengan dataset nyata: test akan mengirim `CLEAR DEFAULT`
     * sungguhan lalu mengunggah ulang berkas asli.
     */
    private function arahkanKeFusekiUji(): void
    {
        config([
            'museum.fuseki.query' => 'http://fuseki.test/museum/query',
            'museum.fuseki.update' => 'http://fuseki.test/museum/update',
            'museum.fuseki.data' => 'http://fuseki.test/museum/data',
        ]);
    }

    private function berkasSementara(string $nama, string $isi): string
    {
        $jalur = storage_path('framework/testing/'.$nama);
        file_put_contents($jalur, $isi);

        return $jalur;
    }

    /**
     * Ontologi minimal yang sah, dengan penanda unik supaya isi request ke-2 bisa
     * dibedakan dari isi request ke-3.
     */
    private function isiOntologiUji(): string
    {
        return <<<'TTL'
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:OntologiUji a owl:Class .
            TTL;
    }

    private function isiDataUji(): string
    {
        return <<<'TTL'
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            res:museum-uji a sdp:StateMuseum .
            TTL;
    }

    /**
     * `FusekiClient` tidak mengganti endpoint `''` dengan config: ia melempar
     * `FusekiException`, sehingga tanpa pre-check di perintah kasus ini keluar
     * dengan kode 1 padahal kontraknya kode 2 ("belum dikonfigurasi").
     */
    public function test_endpoint_kosong_menghasilkan_kode_2(): void
    {
        config(['museum.fuseki.data' => '']);

        Http::preventStrayRequests();

        $this->artisan('museum:upload')
            ->expectsOutputToContain('FUSEKI_UPDATE_ENDPOINT')
            ->expectsOutputToContain('FUSEKI_DATA_ENDPOINT')
            ->assertExitCode(2);

        Http::assertNothingSent();
    }

    /**
     * `clearDefault()` memakai endpoint update, bukan data. Endpoint update kosong
     * harus ditolak lebih dulu, bukan dibiarkan melempar dari `FusekiClient`
     * (yang akan menghasilkan kode 1).
     */
    public function test_endpoint_update_kosong_menghasilkan_kode_2(): void
    {
        config(['museum.fuseki.update' => '']);

        Http::preventStrayRequests();

        $this->artisan('museum:upload')
            ->expectsOutputToContain('FUSEKI_UPDATE_ENDPOINT')
            ->expectsOutputToContain('FUSEKI_DATA_ENDPOINT')
            ->assertExitCode(2);

        Http::assertNothingSent();
    }

    public function test_berkas_turtle_belum_ada_menghasilkan_kode_2(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-turtle-hilang.ttl', $this->isiOntologiUji());
        $turtle = storage_path('framework/testing/upload-uji-tidak-ada.ttl');

        try {
            @unlink($turtle);
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            Http::preventStrayRequests();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas Turtle belum ada')
                ->expectsOutputToContain($turtle)
                ->expectsOutputToContain('php artisan museum:rdf')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Berkas ontologi juga diunggah, jadi ia harus diperiksa sebelum `clearDefault()`.
     *
     * Tanpa pemeriksaan ini `file_get_contents()` mengembalikan `false`, koersi tipe
     * mengubahnya menjadi `''`, dan `upload()` mengirim body kosong tanpa melempar
     * apa pun — perintah tampak sukses sementara dataset sudah dikosongkan.
     */
    public function test_berkas_ontologi_hilang_menghasilkan_kode_2_tanpa_menyentuh_fuseki(): void
    {
        $ontologi = storage_path('framework/testing/upload-uji-ontologi-tidak-ada.ttl');
        $turtle = $this->berkasSementara('upload-uji-data-ontologi-hilang.ttl', $this->isiDataUji());

        try {
            @unlink($ontologi);
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 500)]);

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas ontologi tidak ditemukan')
                ->expectsOutputToContain($ontologi)
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Berkas ontologi yang **ada** tetapi tidak bisa dibaca isinya.
     *
     * `is_file()` dan `is_readable()` saja tidak cukup: keduanya bisa lolos
     * (mis. izin berubah di antara pemeriksaan dan pembacaan, atau berkas
     * terhapus tepat setelah diperiksa). Tanpa pemeriksaan `=== false` pada
     * `file_get_contents()`, `false` dipaksa menjadi `''` oleh koersi tipe dan
     * terkirim sebagai body kosong — perintah mencetak sukses sementara dataset
     * sudah dikosongkan `clearDefault()`.
     *
     * Berkas tidak terbaca disimulasikan lewat stream wrapper karena `chmod()`
     * tidak berpengaruh di Windows: `is_file()`/`is_readable()` mengembalikan
     * `true`, `file_get_contents()` mengembalikan `false`.
     */
    public function test_berkas_ontologi_tidak_terbaca_menghasilkan_kode_2_tanpa_menyentuh_fuseki(): void
    {
        $turtle = $this->berkasSementara('upload-uji-data-ontologi-tak-terbaca.ttl', $this->isiDataUji());

        stream_wrapper_register('ujitakbaca', BerkasTakTerbaca::class);

        try {
            config([
                'museum.paths.ontology' => 'ujitakbaca://ontologi',
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 200)]);

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas tidak bisa dibaca')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            stream_wrapper_unregister('ujitakbaca');
            @unlink($turtle);
        }
    }

    /**
     * Penjaga tambahan: berkas Turtle hilang tidak boleh mengirim satu request pun,
     * apalagi `CLEAR DEFAULT`.
     */
    public function test_tidak_ada_request_bila_berkas_hilang(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-request-nol.ttl', $this->isiOntologiUji());
        $turtle = storage_path('framework/testing/upload-uji-data-tidak-ada.ttl');

        try {
            @unlink($turtle);
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 200)]);

            $this->artisan('museum:upload')->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Urutan dan isi tiga request diukur, bukan sekadar jumlahnya.
     *
     * Penanda unik (`sdp:OntologiUji` vs `sdp:StateMuseum`) membuat mutasi
     * "unggah data dulu, ontologi kemudian" terdeteksi: assertion lama yang hanya
     * memeriksa `/museum/data` di kedua request tetap lolos pada urutan terbalik.
     */
    public function test_urutan_clear_lalu_ontologi_lalu_data(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-urutan.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-urutan.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 200)]);

            $this->artisan('museum:upload')->assertExitCode(0);

            $terkirim = Http::recorded()->map(fn (array $pasangan): array => [
                'url' => $pasangan[0]->url(),
                'body' => $pasangan[0]->body(),
                'content_type' => $pasangan[0]->header('Content-Type')[0] ?? '',
            ])->all();

            $this->assertCount(3, $terkirim);

            $this->assertStringContainsString('/museum/update', $terkirim[0]['url']);
            $this->assertStringContainsString('CLEAR', $terkirim[0]['body']);
            $this->assertStringContainsString('application/x-www-form-urlencoded', $terkirim[0]['content_type']);

            $this->assertStringContainsString('/museum/data', $terkirim[1]['url']);
            $this->assertStringContainsString('text/turtle', $terkirim[1]['content_type']);
            $this->assertStringContainsString('OntologiUji', $terkirim[1]['body']);
            $this->assertStringNotContainsString('StateMuseum', $terkirim[1]['body']);

            $this->assertStringContainsString('/museum/data', $terkirim[2]['url']);
            $this->assertStringContainsString('text/turtle', $terkirim[2]['content_type']);
            $this->assertStringContainsString('StateMuseum', $terkirim[2]['body']);
            $this->assertStringNotContainsString('OntologiUji', $terkirim[2]['body']);
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    public function test_fuseki_menolak_menghasilkan_kode_1(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-ditolak.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-ditolak.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 500)]);

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Fuseki tidak dapat dihubungi')
                ->expectsOutputToContain('status 500')
                ->assertExitCode(1);
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Kegagalan Fuseki harus keluar sebagai pesan berbahasa Indonesia, bukan
     * stack trace: klien sudah menerjemahkan semua kegagalan ke `FusekiException`,
     * dan perintah wajib menangkapnya.
     */
    public function test_pesan_galat_fuseki_bukan_stack_trace(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-stack.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-stack.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 500)]);

            $this->artisan('museum:upload')
                ->expectsOutputToContain('http://fuseki.test/museum/update')
                ->doesntExpectOutputToContain('Stack trace')
                ->doesntExpectOutputToContain('FusekiException')
                ->doesntExpectOutputToContain('#0 ')
                ->assertExitCode(1);
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Inferensi OWL di Fuseki hanya aktif bila Fuseki dijalankan dengan `--config`.
     * Pengguna harus diingatkan, karena tanpa itu query inferensi diam-diam kosong.
     */
    public function test_sukses_mencetak_ingatan_config(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-sukses.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-sukses.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            Http::preventStrayRequests();
            Http::fake(['fuseki.test/*' => Http::response('', 200)]);

            $this->artisan('museum:upload')
                ->expectsOutputToContain('--config')
                ->expectsOutputToContain('start-fuseki.ps1')
                ->assertExitCode(0);
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }
}
