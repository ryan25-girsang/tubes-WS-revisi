<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien tipis untuk endpoint SPARQL 1.1 Fuseki (query, update, dan Graph Store Protocol).
 *
 * Bentuk request di sini bukan selera: Fuseki 5.1.0 menolak body JSON
 * (`415 Unsupported: application/json` pada `/query` dan `/update`, serta
 * `400 Unknown content type for triples` pada `/data`). Karena itu semua
 * permintaan query/update dikirim sebagai `application/x-www-form-urlencoded`,
 * dan unggahan Turtle dikirim sebagai body mentah `text/turtle`.
 *
 * Unggahan memakai `POST` (append), bukan `PUT` (replace seluruh default graph),
 * supaya unggahan berikutnya tidak menghapus ontologi dan data yang sudah ada.
 *
 * Janji kelas ini: **setiap** kegagalan transport, status, maupun bentuk balasan
 * keluar sebagai {@see FusekiException} berbahasa Indonesia, sehingga perintah
 * pemanggil tidak pernah berakhir dengan stack trace. Fuseki yang mati melempar
 * `Illuminate\Http\Client\ConnectionException` (bukan `RuntimeException`), jadi
 * exception itu ditangkap dan diterjemahkan di setiap method.
 *
 * Catatan cakupan: saat ini hanya `museum:upload` yang memakai kelas ini, dan
 * hanya lewat `upload()` + `clearDefault()`. `query()`, `ask()`, dan `construct()`
 * disediakan untuk lapisan baca web (halaman museum, `/tanya`, `/metode`) yang
 * berada di luar cakupan pekerjaan data/ontologi ini. Jadi jangan heran bila
 * method itu belum punya pemanggil di `app/` — semuanya sudah diuji dan siap
 * dipakai.
 */
class FusekiClient
{
    private string $queryEndpoint;

    private string $updateEndpoint;

    private string $dataEndpoint;

    private int $timeout;

    /**
     * @param  string|null  $queryEndpoint  default: `config('museum.fuseki.query')`
     * @param  string|null  $updateEndpoint  default: `config('museum.fuseki.update')`
     * @param  string|null  $dataEndpoint  default: `config('museum.fuseki.data')`
     * @param  int|null  $timeout  default: `config('museum.fuseki.timeout')` (null = belum diberikan)
     */
    public function __construct(
        ?string $queryEndpoint = null,
        ?string $updateEndpoint = null,
        ?string $dataEndpoint = null,
        ?int $timeout = null,
    ) {
        $this->queryEndpoint = $queryEndpoint ?? (string) config('museum.fuseki.query');
        $this->updateEndpoint = $updateEndpoint ?? (string) config('museum.fuseki.update');
        $this->dataEndpoint = $dataEndpoint ?? (string) config('museum.fuseki.data');
        $this->timeout = max(1, $timeout ?? (int) config('museum.fuseki.timeout', 30));
    }

    /**
     * Jalankan SELECT dan kembalikan baris asosiatif.
     *
     * Setiap variabel yang ada di `head.vars` selalu hadir sebagai kunci; variabel
     * yang tidak terikat bernilai `null` (bukan string kosong), sesuai bentuk
     * balasan `application/sparql-results+json` Fuseki.
     *
     * @return array<int, array<string, string|null>>
     *
     * @throws FusekiException
     */
    public function query(string $sparql): array
    {
        $endpoint = $this->pastikanEndpoint($this->queryEndpoint, 'query');

        $response = $this->kirim(
            fn () => Http::asForm()
                ->withHeaders(['Accept' => 'application/sparql-results+json'])
                ->timeout($this->timeout)
                ->post($endpoint, ['query' => $sparql]),
            $endpoint,
        );

        $json = $response->json();

        if (! is_array($json) || ! isset($json['results']['bindings']) || ! is_array($json['results']['bindings'])) {
            throw new FusekiException("Balasan Fuseki tidak dapat dibaca di {$endpoint} (status {$response->status()}).");
        }

        $variabel = is_array($json['head']['vars'] ?? null) ? $json['head']['vars'] : [];

        foreach ($variabel as $var) {
            if (! is_scalar($var)) {
                throw new FusekiException("Balasan Fuseki tidak dapat dibaca di {$endpoint} (status {$response->status()}).");
            }
        }

        $baris = [];

        foreach ($json['results']['bindings'] as $binding) {
            if (! is_array($binding)) {
                throw new FusekiException("Balasan Fuseki tidak dapat dibaca di {$endpoint} (status {$response->status()}).");
            }

            $satu = [];

            foreach ($variabel as $var) {
                $satu[(string) $var] = null;
            }

            foreach ($binding as $var => $nilai) {
                $satu[(string) $var] = is_array($nilai) && is_string($nilai['value'] ?? null)
                    ? $nilai['value']
                    : null;
            }

            $baris[] = $satu;
        }

        return $baris;
    }

    /**
     * Jalankan ASK.
     *
     * @throws FusekiException
     */
    public function ask(string $sparql): bool
    {
        $endpoint = $this->pastikanEndpoint($this->queryEndpoint, 'query');

        $response = $this->kirim(
            fn () => Http::asForm()
                ->withHeaders(['Accept' => 'application/sparql-results+json'])
                ->timeout($this->timeout)
                ->post($endpoint, ['query' => $sparql]),
            $endpoint,
        );

        $json = $response->json();

        if (! is_array($json) || ! is_bool($json['boolean'] ?? null)) {
            throw new FusekiException("Balasan Fuseki tidak dapat dibaca di {$endpoint} (status {$response->status()}).");
        }

        return $json['boolean'];
    }

    /**
     * Jalankan CONSTRUCT dan kembalikan body Turtle apa adanya.
     *
     * @throws FusekiException
     */
    public function construct(string $sparql): string
    {
        $endpoint = $this->pastikanEndpoint($this->queryEndpoint, 'query');

        $response = $this->kirim(
            fn () => Http::asForm()
                ->withHeaders(['Accept' => 'text/turtle'])
                ->timeout($this->timeout)
                ->post($endpoint, ['query' => $sparql]),
            $endpoint,
        );

        return $response->body();
    }

    /**
     * Kosongkan default graph lewat endpoint update.
     *
     * @throws FusekiException
     */
    public function clearDefault(): void
    {
        $endpoint = $this->pastikanEndpoint($this->updateEndpoint, 'update');

        $this->kirim(
            fn () => Http::asForm()
                ->timeout($this->timeout)
                ->post($endpoint, ['update' => 'CLEAR DEFAULT']),
            $endpoint,
        );
    }

    /**
     * Unggah Turtle ke default graph (Graph Store Protocol).
     *
     * Sengaja `POST` (append), bukan `PUT` (replace seluruh default graph).
     *
     * @throws FusekiException
     */
    public function upload(string $turtle): void
    {
        $endpoint = $this->pastikanEndpoint($this->dataEndpoint, 'data');

        $this->kirim(
            fn () => Http::withBody($turtle, 'text/turtle')
                ->timeout($this->timeout)
                ->post($endpoint),
            $endpoint,
        );
    }

    /**
     * Tolak endpoint kosong atau tidak berbentuk URL absolut sebelum ada request apa pun.
     *
     * Tanpa pemeriksaan scheme+host, nilai seperti `http://` di `.env` baru meledak di
     * dalam Guzzle sebagai `MalformedUriException` (turunan `InvalidArgumentException`,
     * bukan `RuntimeException`), sehingga lolos dari janji "semua kegagalan transport
     * keluar sebagai FusekiException".
     *
     * @throws FusekiException
     */
    private function pastikanEndpoint(string $endpoint, string $nama): string
    {
        $endpoint = trim($endpoint);

        if ($endpoint === '') {
            throw new FusekiException(
                "Endpoint Fuseki untuk {$nama} belum diisi. "
                .'Isi FUSEKI_'.strtoupper($nama).'_ENDPOINT di .env atau config/museum.php.',
            );
        }

        $bagian = parse_url($endpoint);

        if ($bagian === false || ! isset($bagian['scheme'], $bagian['host'])) {
            throw new FusekiException(
                "Endpoint Fuseki tidak valid: {$endpoint}. "
                .'Periksa FUSEKI_'.strtoupper($nama).'_ENDPOINT di .env atau config/museum.php.',
            );
        }

        return $endpoint;
    }

    /**
     * Kirim request dan terjemahkan semua kegagalan transport/status ke FusekiException.
     *
     * @param  callable(): Response  $kirim
     *
     * @throws FusekiException
     */
    private function kirim(callable $kirim, string $endpoint): Response
    {
        try {
            $response = $kirim();
        } catch (ConnectionException $e) {
            throw new FusekiException(
                "Fuseki tidak dapat dihubungi di {$endpoint}. Pastikan Fuseki sudah menyala "
                ."(\\jena\\start-fuseki.ps1). Penyebab: {$e->getMessage()}",
                previous: $e,
            );
        }

        if (! $response->successful()) {
            throw new FusekiException("Fuseki tidak dapat dihubungi di {$endpoint} (status {$response->status()}).");
        }

        return $response;
    }
}
