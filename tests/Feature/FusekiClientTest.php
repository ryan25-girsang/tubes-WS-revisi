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
        $this->client()->query('SELECT * WHERE { ?s ?p ?o }');
    }

    public function test_clear_default_memakai_endpoint_update(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('', 200)]);
        $this->client()->clearDefault();
        Http::assertSent(fn ($request) => $request->url() === 'http://fuseki.test/museum/update'
            && str_contains($request['update'] ?? '', 'CLEAR DEFAULT'));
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

        Http::assertSent(fn ($request) => str_contains($request->header('Content-Type')[0] ?? '', 'application/x-www-form-urlencoded'));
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

        $this->expectException(FusekiException::class);
        $this->expectExceptionMessageMatches('/Fuseki/');
        $this->client()->query('SELECT * WHERE { ?s ?p ?o }');
    }

    public function test_balasan_bukan_json_melempar_fuseki_exception(): void
    {
        Http::preventStrayRequests();
        Http::fake(['fuseki.test/*' => Http::response('<html>Server Error</html>', 200)]);

        $this->expectException(FusekiException::class);
        $this->client()->query('SELECT * WHERE { ?s ?p ?o }');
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
}
