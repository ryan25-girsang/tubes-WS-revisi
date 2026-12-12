<?php

namespace Tests\Feature;

use App\Services\FusekiClient;
use App\Services\FusekiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FusekiClientTest extends TestCase
{
    private function client(): FusekiClient
    {
        return new FusekiClient(
            'http://fuseki.test/museum/query',
            'http://fuseki.test/museum/update',
            'http://fuseki.test/museum/data',
            10,
        );
    }

    public function test_query_mengembalikan_baris_asosiatif(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['nama', 'tahun']],
                'results' => ['bindings' => [
                    ['nama' => ['type' => 'literal', 'value' => 'Museum Aceh'], 'tahun' => ['type' => 'literal', 'value' => '1915']],
                ]],
            ], 200),
        ]);

        $baris = $this->client()->query('SELECT ?nama ?tahun WHERE { ?s ?p ?o }');
        $this->assertCount(1, $baris);
        $this->assertSame('Museum Aceh', $baris[0]['nama']);
        $this->assertSame('1915', $baris[0]['tahun']);
    }

    public function test_query_kosong_mengembalikan_array_kosong(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['nama']],
                'results' => ['bindings' => []],
            ], 200),
        ]);
        $this->assertSame([], $this->client()->query('SELECT ?nama WHERE { ?s ?p ?o }'));
    }

    public function test_binding_yang_tidak_ada_menjadi_null(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'fuseki.test/*' => Http::response([
                'head' => ['vars' => ['a', 'b']],
                'results' => ['bindings' => [['a' => ['type' => 'literal', 'value' => 'x']]]],
            ], 200),
        ]);
        $baris = $this->client()->query('SELECT ?a ?b WHERE { ?s ?p ?o }');
        $this->assertNull($baris[0]['b']);
    }

    public function test_ask_mengembalikan_boolean(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response(['head' => [], 'boolean' => true], 200)]);
        $this->assertTrue($this->client()->ask('ASK { ?s ?p ?o }'));
    }

    public function test_ask_mengembalikan_false(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response(['head' => [], 'boolean' => false], 200)]);
        $this->assertFalse($this->client()->ask('ASK { ?s ?p ?o }'));
    }

    public function test_construct_mengembalikan_turtle(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('<https://a.example/s> <https://a.example/p> "x" .', 200)]);
        $this->assertStringContainsString('a.example', $this->client()->construct('CONSTRUCT { ?s ?p ?o } WHERE { ?s ?p ?o }'));
    }

    public function test_koneksi_gagal_melempar_fuseki_exception_berpesan_indonesia(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 500)]);
        $this->expectException(FusekiException::class);
        $this->expectExceptionMessageMatches('/Fuseki/');
        $this->expectExceptionMessageMatches('/fuseki\.test\/museum\/query/');
        $this->client()->query('SELECT * WHERE { ?s ?p ?o }');
    }

    // --- Status gagal harus melempar FusekiException di SETIAP method ---
    // Method yang memvalidasi bentuk balasan (query/ask) sudah melempar dari validasi JSON,
    // jadi hanya method tanpa validasi balasan yang membuktikan blok `! $response->successful()`.

    public function test_upload_status_gagal_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 401)]);

        $this->expectException(FusekiException::class);
        $this->expectExceptionMessageMatches('/401/');
        $this->client()->upload('@prefix sdp: <https://x/> .');
    }

    public function test_clear_default_status_gagal_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 500)]);

        $this->expectException(FusekiException::class);
        $this->expectExceptionMessageMatches('/500/');
        $this->client()->clearDefault();
    }

    public function test_construct_status_gagal_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('<html>401 Unauthorized</html>', 500)]);

        // Body galat tidak boleh lolos sebagai Turtle.
        $this->expectException(FusekiException::class);
        $this->expectExceptionMessageMatches('/500/');
        $this->client()->construct('CONSTRUCT { ?s ?p ?o } WHERE { ?s ?p ?o }');
    }

    public function test_clear_default_memakai_endpoint_update(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);
        $this->client()->clearDefault();
        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/update'
            && str_contains($request['update'] ?? '', 'CLEAR DEFAULT')
            && str_contains($request->header('Content-Type')[0] ?? '', 'application/x-www-form-urlencoded'));
    }

    public function test_upload_mengirim_turtle_ke_endpoint_data(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);
        $this->client()->upload('@prefix sdp: <https://museumsumatera.id/ontology#> .');
        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/data'
            && $request->method() === 'POST');
    }

    // --- Test penjaga: bentuk request yang benar-benar diterima Fuseki ---

    public function test_query_memakai_form_urlencoded(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response([
            'head' => ['vars' => ['nama']],
            'results' => ['bindings' => []],
        ], 200)]);

        $this->client()->query('SELECT ?nama WHERE { ?s ?p ?o }');

        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/query'
            && str_contains($request->header('Content-Type')[0] ?? '', 'application/x-www-form-urlencoded')
            && str_contains($request->body(), 'query='));
    }

    public function test_construct_memakai_form_dan_accept_turtle(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('<https://a.example/s> <https://a.example/p> "x" .', 200)]);

        $this->client()->construct('CONSTRUCT { ?s ?p ?o } WHERE { ?s ?p ?o }');

        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/query'
            && str_contains($request->header('Content-Type')[0] ?? '', 'application/x-www-form-urlencoded')
            && ($request->header('Accept')[0] ?? '') === 'text/turtle'
            && str_contains($request->body(), 'query='));
    }

    public function test_upload_memakai_post_bukan_put(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);

        $this->client()->upload('@prefix sdp: <https://museumsumatera.id/ontology#> .');

        Http::assertSent(fn ($request) => $request->method() === 'POST');
        Http::assertNotSent(fn ($request) => $request->method() === 'PUT');
    }

    public function test_upload_mengirim_body_turtle_mentah_tanpa_escape(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);

        $turtle = "@prefix sdp: <https://museumsumatera.id/ontology#> .\n<sdp:a> <sdp:b> \"c/d\" .";
        $this->client()->upload($turtle);

        // Fuseki menolak body yang di-JSON-encode: "Illegal escape sequence value: /".
        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/data'
            && $request->body() === $turtle
            && str_contains($request->header('Content-Type')[0] ?? '', 'text/turtle'));
    }

    public function test_koneksi_mati_melempar_fuseki_exception_bukan_connection_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn () => throw new ConnectionException('cURL error 7'));

        try {
            $this->client()->query('SELECT * WHERE { ?s ?p ?o }');
            $this->fail('Koneksi mati seharusnya melempar FusekiException.');
        } catch (FusekiException $e) {
            $this->assertStringContainsString('Fuseki', $e->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $e->getPrevious());
        }
    }

    public function test_balasan_bukan_json_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('<html>Server Error</html>', 200)]);

        $this->expectException(FusekiException::class);
        $this->client()->query('SELECT * WHERE { ?s ?p ?o }');
    }

    public function test_binding_non_array_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response([
            'head' => ['vars' => ['a']],
            'results' => ['bindings' => ['bukan-array']],
        ], 200)]);

        $this->expectException(FusekiException::class);
        $this->client()->query('SELECT ?a WHERE { ?s ?p ?o }');
    }

    public function test_head_vars_non_scalar_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response([
            'head' => ['vars' => [['bersarang' => true]]],
            'results' => ['bindings' => [['a' => ['type' => 'literal', 'value' => 'x']]]],
        ], 200)]);

        // Tanpa guard is_scalar(), `(string) ['bersarang' => true]` memicu
        // ErrorException "Array to string conversion" yang bocor ke pemanggil.
        $this->expectException(FusekiException::class);
        $this->client()->query('SELECT ?a WHERE { ?s ?p ?o }');
    }

    public function test_balasan_ask_tanpa_boolean_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response(['head' => [], 'boolean' => 'true'], 200)]);

        $this->expectException(FusekiException::class);
        $this->client()->ask('ASK { ?s ?p ?o }');
    }

    // --- Test penjaga: endpoint kosong harus ditolak sebelum request ---

    public function test_endpoint_kosong_melempar_fuseki_exception_tanpa_request(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);

        $kasus = [
            'query' => fn () => (new FusekiClient('', 'http://fuseki.test/museum/update', 'http://fuseki.test/museum/data', 10))->query('SELECT * WHERE { ?s ?p ?o }'),
            'update' => fn () => (new FusekiClient('http://fuseki.test/museum/query', '', 'http://fuseki.test/museum/data', 10))->clearDefault(),
            'data' => fn () => (new FusekiClient('http://fuseki.test/museum/query', 'http://fuseki.test/museum/update', '', 10))->upload('@prefix sdp: <https://museumsumatera.id/ontology#> .'),
        ];

        foreach ($kasus as $nama => $jalankan) {
            try {
                $jalankan();
                $this->fail("Endpoint {$nama} kosong seharusnya melempar FusekiException.");
            } catch (FusekiException $e) {
                $this->assertStringContainsString('endpoint', strtolower($e->getMessage()), "Pesan untuk endpoint {$nama} tidak menyebut endpoint.");
            }
        }

        Http::assertNothingSent();
    }

    // --- Test penjaga: endpoint tidak berbentuk URL absolut harus ditolak sebelum request ---

    public function test_endpoint_tidak_valid_melempar_fuseki_exception_tanpa_request(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);

        $kasus = [
            'query' => fn () => (new FusekiClient('http://', 'http://fuseki.test/museum/update', 'http://fuseki.test/museum/data', 10))->query('SELECT * WHERE { ?s ?p ?o }'),
            'update' => fn () => (new FusekiClient('http://fuseki.test/museum/query', 'http://:3030/q', 'http://fuseki.test/museum/data', 10))->clearDefault(),
            'data' => fn () => (new FusekiClient('http://fuseki.test/museum/query', 'http://fuseki.test/museum/update', 'http://host:abc/q', 10))->upload('@prefix sdp: <https://museumsumatera.id/ontology#> .'),
        ];

        foreach ($kasus as $nama => $jalankan) {
            try {
                $jalankan();
                $this->fail("Endpoint {$nama} tidak valid seharusnya melempar FusekiException.");
            } catch (FusekiException $e) {
                // Tanpa guard ini, Guzzle melempar MalformedUriException mentah
                // (turunan InvalidArgumentException, bukan RuntimeException).
                $this->assertStringContainsString('tidak valid', $e->getMessage(), "Pesan untuk endpoint {$nama} tidak menyebut 'tidak valid'.");
            }
        }

        Http::assertNothingSent();
    }

    public function test_endpoint_tidak_valid_memuat_endpoint_dan_nama_variabel(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);

        try {
            (new FusekiClient('http://', 'http://fuseki.test/museum/update', 'http://fuseki.test/museum/data', 10))
                ->query('SELECT * WHERE { ?s ?p ?o }');
            $this->fail('Endpoint tidak valid seharusnya melempar FusekiException.');
        } catch (FusekiException $e) {
            $this->assertStringContainsString('http://', $e->getMessage());
            $this->assertStringContainsString('FUSEKI_QUERY_ENDPOINT', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    // --- Test penjaga: fallback config + timeout benar-benar terpasang pada request ---

    public function test_endpoint_dan_timeout_jatuh_ke_config(): void
    {
        Http::preventStrayRequests();

        $terlihat = [];

        // Middleware global menerima $options hasil merge, yaitu opsi yang benar-benar
        // diserahkan ke Guzzle. Inilah satu-satunya tempat `timeout()` bisa dibuktikan
        // tanpa mengirim request sungguhan.
        Http::globalMiddleware(function ($handler) use (&$terlihat) {
            return function ($request, $options) use ($handler, &$terlihat) {
                $terlihat[] = ['url' => (string) $request->getUri(), 'timeout' => $options['timeout'] ?? null];

                return $handler($request, $options);
            };
        });

        Http::fake(['fuseki.test/*' => Http::response([
            'head' => ['vars' => ['nama']],
            'results' => ['bindings' => []],
        ], 200)]);

        config([
            'museum.fuseki.query' => 'http://fuseki.test/museum/query',
            'museum.fuseki.timeout' => 45,
        ]);

        (new FusekiClient)->query('SELECT ?nama WHERE { ?s ?p ?o }');

        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/query');

        $this->assertCount(1, $terlihat);
        $this->assertSame('http://fuseki.test/museum/query', $terlihat[0]['url']);
        $this->assertSame(45, $terlihat[0]['timeout']);
    }

    public function test_timeout_argumen_eksplisit_menang_atas_config(): void
    {
        Http::preventStrayRequests();

        $terlihat = [];

        Http::globalMiddleware(function ($handler) use (&$terlihat) {
            return function ($request, $options) use ($handler, &$terlihat) {
                $terlihat[] = $options['timeout'] ?? null;

                return $handler($request, $options);
            };
        });

        Http::fake(['fuseki.test/*' => Http::response('', 200)]);

        config(['museum.fuseki.timeout' => 45]);

        $this->client()->clearDefault();

        $this->assertSame([10], $terlihat);
    }

    public function test_timeout_di_clamp_minimal_satu_detik(): void
    {
        Http::preventStrayRequests();

        $terlihat = [];

        Http::globalMiddleware(function ($handler) use (&$terlihat) {
            return function ($request, $options) use ($handler, &$terlihat) {
                $terlihat[] = $options['timeout'] ?? null;

                return $handler($request, $options);
            };
        });

        Http::fake(['*' => Http::response('', 200)]);

        config(['museum.fuseki.timeout' => 0]);

        (new FusekiClient)->clearDefault();

        $this->assertSame([1], $terlihat);
    }
}
