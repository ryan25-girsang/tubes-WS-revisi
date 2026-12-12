<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Stream wrapper palsu untuk mengunci pemeriksaan berkas tanpa bergantung pada
 * izin filesystem sungguhan (`chmod()` tidak berpengaruh di Windows).
 *
 * Mode `url_stat()` bisa diatur lewat {@see BerkasTakTerbaca::$mode}:
 *
 * - `0100644` (bit baca ada): `is_file()` true, `is_readable()` true, tetapi
 *   `stream_open()` gagal sehingga `file_get_contents()` mengembalikan `false`.
 * - `0100000` (tanpa bit baca): `is_file()` **true** tetapi `is_readable()`
 *   **false** — inilah satu-satunya cara menjangkau cabang `is_readable()` di
 *   Windows, karena berkas sungguhan yang tidak terbaca tidak bisa dibuat.
 *
 * Kedua mode dipakai supaya penjaga `is_readable()` dan penjaga
 * `file_get_contents() === false` terkunci oleh test yang berbeda.
 */
class BerkasTakTerbaca
{
    /** @var resource|null */
    public $context;

    /** Mode yang dilaporkan `url_stat()`; `0100000` = tanpa bit baca. */
    public static int $mode = 0100644;

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return [
            'dev' => 0,
            'ino' => 0,
            'mode' => self::$mode,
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

    /**
     * `Http::assertNothingSent()` hanya bermakna bila `Factory::$recording` menyala,
     * dan itu hanya terjadi lewat `fake()`/`record()`. Dengan `preventStrayRequests()`
     * saja, `recorded()` selalu kosong sehingga assertion "tidak ada request" lulus
     * bahkan setelah ada request sungguhan. Karena itu setiap test yang memakai
     * `assertNothingSent()` wajib memasang stub: `preventStrayRequests()` dulu, baru
     * `fake()`.
     */
    private function pasangHttpPalsu(int $status = 200): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', $status)]);
    }

    private function berkasSementara(string $nama, string $isi): string
    {
        $jalur = storage_path('framework/testing/'.$nama);
        file_put_contents($jalur, $isi);

        return $jalur;
    }

    /**
     * Daftarkan stream wrapper dengan mode `url_stat()` tertentu.
     *
     * `clearstatcache()` dipanggil karena PHP menyimpan hasil stat per path, dan
     * mode wrapper berubah antar test.
     */
    private function daftarkanWrapper(string $skema, int $mode): void
    {
        BerkasTakTerbaca::$mode = $mode;
        clearstatcache();
        stream_wrapper_register($skema, BerkasTakTerbaca::class);
    }

    private function lepasWrapper(string $skema): void
    {
        stream_wrapper_unregister($skema);
        BerkasTakTerbaca::$mode = 0100644;
        clearstatcache();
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

        $this->pasangHttpPalsu();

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

        $this->pasangHttpPalsu();

        $this->artisan('museum:upload')
            ->expectsOutputToContain('FUSEKI_UPDATE_ENDPOINT')
            ->expectsOutputToContain('FUSEKI_DATA_ENDPOINT')
            ->assertExitCode(2);

        Http::assertNothingSent();
    }

    /**
     * Nilai config yang bukan string (mis. array dari `.env`/override yang salah
     * bentuk) tidak boleh meledak sebagai `ErrorException: Array to string
     * conversion` — exception itu tidak tertangkap `catch (FusekiException)`, jadi
     * stack trace bocor sebelum satu request pun dikirim. Nilai non-string
     * diperlakukan sebagai "belum diisi" sehingga jalur exit 2 yang menanganinya.
     */
    public function test_config_bukan_string_menghasilkan_kode_2_bukan_exception(): void
    {
        $turtle = $this->berkasSementara('upload-uji-data-config-array.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => ['bukan', 'string'],
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas ontologi tidak ditemukan atau tidak bisa dibaca')
                ->doesntExpectOutputToContain('Array to string conversion')
                ->doesntExpectOutputToContain('Stack trace')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($turtle);
        }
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

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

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
            $this->pasangHttpPalsu(500);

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

        $this->daftarkanWrapper('ujitakbaca', 0100644);

        try {
            config([
                'museum.paths.ontology' => 'ujitakbaca://ontologi',
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas ontologi tidak bisa dibaca')
                ->expectsOutputToContain('ujitakbaca://ontologi')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            $this->lepasWrapper('ujitakbaca');
            @unlink($turtle);
        }
    }

    /**
     * Cabang `is_readable()` untuk **ontologi**: `is_file()` true tetapi bit baca
     * tidak ada.
     *
     * Tanpa test ini, menghapus `is_readable($ontologi)` dari perintah tidak
     * terdeteksi: test berkas-hilang sudah tertolak `is_file()` lebih dulu, dan
     * `file_get_contents()` pada wrapper mode `0100000` gagal di jalur baca
     * (pesan berbeda), sehingga mutasi lolos. Mode `0100000` membuat
     * `is_file()` tetap true sementara `is_readable()` false.
     */
    public function test_berkas_ontologi_tak_terbaca_karena_izin_menghasilkan_kode_2(): void
    {
        $turtle = $this->berkasSementara('upload-uji-data-ontologi-izin.ttl', $this->isiDataUji());

        $this->daftarkanWrapper('ujiizinontologi', 0100000);

        try {
            config([
                'museum.paths.ontology' => 'ujiizinontologi://ontologi',
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas ontologi tidak ditemukan atau tidak bisa dibaca')
                ->expectsOutputToContain('ujiizinontologi://ontologi')
                ->doesntExpectOutputToContain('Berkas ontologi tidak bisa dibaca')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            $this->lepasWrapper('ujiizinontologi');
            @unlink($turtle);
        }
    }

    /**
     * Cabang `is_readable()` untuk **Turtle**: `is_file()` true tetapi bit baca
     * tidak ada. Tanpa test ini, menghapus `is_readable($turtle)` tidak terdeteksi.
     */
    public function test_berkas_turtle_tak_terbaca_karena_izin_menghasilkan_kode_2(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-data-izin.ttl', $this->isiOntologiUji());

        $this->daftarkanWrapper('ujiizindata', 0100000);

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => 'ujiizindata://data',
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas Turtle belum ada atau tidak bisa dibaca')
                ->expectsOutputToContain('ujiizindata://data')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            $this->lepasWrapper('ujiizindata');
            @unlink($ontologi);
        }
    }

    /**
     * Berkas 0 byte: `is_file()`/`is_readable()` lolos dan `file_get_contents()`
     * mengembalikan `''` (bukan `false`), sehingga penjaga `=== false` tidak
     * menangkapnya. Tanpa penjaga isi kosong, perintah mengosongkan dataset,
     * mengirim body kosong untuk ontologi, lalu mengunggah data tanpa deklarasi
     * kelas/properti — dan mencetak sukses.
     */
    public function test_berkas_ontologi_kosong_menghasilkan_kode_2_tanpa_menyentuh_fuseki(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-kosong.ttl', '');
        $turtle = $this->berkasSementara('upload-uji-data-ontologi-kosong.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas ontologi kosong')
                ->expectsOutputToContain($ontologi)
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Berkas Turtle 0 byte: tanpa penjaga isi kosong, `CLEAR DEFAULT` dan unggahan
     * ontologi sudah jalan lalu body kosong dikirim sebagai "data" — dataset
     * berisi ontologi tanpa satu pun triple data, dan perintah mencetak sukses.
     */
    public function test_berkas_turtle_kosong_menghasilkan_kode_2_tanpa_menyentuh_fuseki(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-data-kosong.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-kosong.ttl', '');

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas Turtle kosong')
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
     * Berkas berisi spasi/baris baru saja sama tidak bergunanya bagi Fuseki
     * seperti berkas 0 byte, jadi pemeriksaan isi memakai `trim()`. Test ini
     * membedakan `trim($isi) === ''` dari `$isi === ''`.
     */
    public function test_berkas_ontologi_berisi_spasi_saja_ditolak(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-spasi.ttl', "   \n\t\n");
        $turtle = $this->berkasSementara('upload-uji-data-ontologi-spasi.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas ontologi kosong')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Pasangan test sebelumnya untuk berkas Turtle: `trim($isi) === ''` vs
     * `$isi === ''`.
     */
    public function test_berkas_turtle_berisi_spasi_saja_ditolak(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-data-spasi.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-spasi.ttl', " \t\n  \n");

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('Berkas Turtle kosong')
                ->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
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
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')->assertExitCode(2);

            Http::assertNothingSent();
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * Path berisi spasi di ujung harus di-trim **dan** nilai ter-trim itu yang
     * dipakai untuk `is_file()`/`is_readable()`/`file_get_contents()` serta pesan.
     *
     * Tanpa konsistensi ini, path `"  ...ttl  "` ditolak dengan pesan yang
     * mencetak spasi tak terlihat (sulit didiagnosis), padahal
     * `FusekiClient::pastikanEndpoint()` men-trim dan memakai nilai ter-trim.
     */
    public function test_path_dengan_spasi_di_ujung_tetap_diunggah(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-spasi-path.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-spasi-path.ttl', $this->isiDataUji());

        try {
            config([
                'museum.paths.ontology' => "  {$ontologi}  ",
                'museum.paths.turtle' => "\t{$turtle}\n",
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->doesntExpectOutputToContain('tidak ditemukan')
                ->assertExitCode(0);

            $this->assertCount(3, Http::recorded());
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }

    /**
     * `museum.fuseki.query` tidak dipakai perintah ini, jadi endpoint query kosong
     * tidak boleh menghalangi unggahan. Tanpa test ini, mutasi yang ikut menolak
     * `query` kosong lolos tanpa terdeteksi.
     */
    public function test_query_kosong_tidak_menghalangi_unggahan(): void
    {
        $ontologi = $this->berkasSementara('upload-uji-ontologi-query-kosong.ttl', $this->isiOntologiUji());
        $turtle = $this->berkasSementara('upload-uji-data-query-kosong.ttl', $this->isiDataUji());

        try {
            $this->arahkanKeFusekiUji();
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
                'museum.fuseki.query' => '',
            ]);

            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')->assertExitCode(0);

            $this->assertCount(3, Http::recorded());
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
     *
     * Method juga diperiksa: `upload()` wajib `POST` (append), bukan `PUT`
     * (replace). Tanpa assertion method di sini, mutasi POST→PUT hanya tertangkap
     * `FusekiClientTest`, bukan di tingkat perintah.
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
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')->assertExitCode(0);

            $terkirim = Http::recorded()->map(fn (array $pasangan): array => [
                'url' => $pasangan[0]->url(),
                'method' => $pasangan[0]->method(),
                'body' => $pasangan[0]->body(),
                'content_type' => $pasangan[0]->header('Content-Type')[0] ?? '',
            ])->all();

            $this->assertCount(3, $terkirim);

            $this->assertStringContainsString('/museum/update', $terkirim[0]['url']);
            $this->assertSame('POST', $terkirim[0]['method']);
            $this->assertStringContainsString('CLEAR', $terkirim[0]['body']);
            $this->assertStringContainsString('application/x-www-form-urlencoded', $terkirim[0]['content_type']);

            $this->assertStringContainsString('/museum/data', $terkirim[1]['url']);
            $this->assertSame('POST', $terkirim[1]['method']);
            $this->assertStringContainsString('text/turtle', $terkirim[1]['content_type']);
            $this->assertStringContainsString('OntologiUji', $terkirim[1]['body']);
            $this->assertStringNotContainsString('StateMuseum', $terkirim[1]['body']);

            $this->assertStringContainsString('/museum/data', $terkirim[2]['url']);
            $this->assertSame('POST', $terkirim[2]['method']);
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
            $this->pasangHttpPalsu(500);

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
            $this->pasangHttpPalsu(500);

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
     *
     * Pesan sukses juga mencetak ukuran isi yang **benar-benar terkirim**, supaya
     * pengguna bisa membandingkannya dengan ukuran berkas di disk.
     */
    public function test_sukses_mencetak_ingatan_config(): void
    {
        $isiOntologi = $this->isiOntologiUji();
        $isiData = $this->isiDataUji();

        $ontologi = $this->berkasSementara('upload-uji-ontologi-sukses.ttl', $isiOntologi);
        $turtle = $this->berkasSementara('upload-uji-data-sukses.ttl', $isiData);

        try {
            config([
                'museum.paths.ontology' => $ontologi,
                'museum.paths.turtle' => $turtle,
            ]);

            $this->arahkanKeFusekiUji();
            $this->pasangHttpPalsu();

            $this->artisan('museum:upload')
                ->expectsOutputToContain('--config')
                ->expectsOutputToContain('start-fuseki.ps1')
                ->expectsOutputToContain('Unggahan selesai: ontologi ('.strlen($isiOntologi).' byte)')
                ->expectsOutputToContain('data ('.strlen($isiData).' byte)')
                ->assertExitCode(0);

            $this->assertCount(3, Http::recorded());
        } finally {
            @unlink($ontologi);
            @unlink($turtle);
        }
    }
}
