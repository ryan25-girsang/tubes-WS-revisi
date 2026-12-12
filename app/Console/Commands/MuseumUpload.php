<?php

namespace App\Console\Commands;

use App\Services\FusekiClient;
use App\Services\FusekiException;
use Illuminate\Console\Command;

/**
 * Mengosongkan default graph Fuseki lalu mengunggah ontologi dan data museum.
 *
 * Urutan langkah di `handle()` bukan selera: `clearDefault()` adalah operasi
 * destruktif, jadi **semua** pemeriksaan konfigurasi, keberadaan berkas, dan
 * pembacaan isi berkas harus selesai lebih dulu. Kalau tidak, perintah bisa
 * mengosongkan dataset lalu gagal di tengah, dan pengguna kehilangan data tanpa
 * mendapat pengganti.
 *
 * Ontologi diunggah **lebih dulu**, baru data. `FusekiClient::upload()` memakai
 * `POST` (append), bukan `PUT` (replace), sehingga unggahan kedua tidak menghapus
 * ontologi yang baru masuk.
 */
class MuseumUpload extends Command
{
    protected $signature = 'museum:upload';

    protected $description = 'Kosongkan graph lalu unggah ontologi dan data ke Fuseki';

    public function handle(): int
    {
        // Langkah 1 — konfigurasi endpoint. Diperiksa di sini, bukan dibiarkan
        // melempar dari FusekiClient: endpoint kosong di klien keluar sebagai
        // FusekiException (kode 1), padahal kontraknya "belum dikonfigurasi" (kode 2).
        // `museum.fuseki.query` sengaja TIDAK diperiksa — perintah ini tidak memakainya.
        $update = (string) config('museum.fuseki.update');
        $data = (string) config('museum.fuseki.data');

        if (trim($update) === '' || trim($data) === '') {
            $this->error('Endpoint Fuseki belum diisi: periksa FUSEKI_UPDATE_ENDPOINT dan FUSEKI_DATA_ENDPOINT.');

            return self::INVALID;
        }

        // Langkah 2 — keberadaan dan keterbacaan KEDUA berkas. Berkas ontologi
        // diperiksa juga: `upload()` bertipe `string`, jadi `file_get_contents()`
        // yang mengembalikan `false` akan menjadi string kosong dan terkirim sebagai
        // body kosong tanpa melempar apa pun — perintah tampak sukses padahal
        // ontologi tidak terunggah.
        $ontologi = (string) config('museum.paths.ontology');
        $turtle = (string) config('museum.paths.turtle');

        if (trim($ontologi) === '' || ! is_file($ontologi) || ! is_readable($ontologi)) {
            $this->error("Berkas ontologi tidak ditemukan atau tidak bisa dibaca: {$ontologi}");

            return self::INVALID;
        }

        if (trim($turtle) === '' || ! is_file($turtle) || ! is_readable($turtle)) {
            $this->error("Berkas Turtle belum ada: {$turtle}");
            $this->line('Jalankan dulu: php artisan museum:rdf');

            return self::INVALID;
        }

        // Langkah 3 — baca isi keduanya sebelum menyentuh Fuseki, dan tolak `false`
        // secara eksplisit (jangan bergantung pada koersi tipe). Peringatan PHP
        // ditekan supaya kegagalan baca tidak keluar sebagai stack trace; kegagalan
        // tetap terdeteksi lewat nilai `false`.
        $isiOntologi = @file_get_contents($ontologi);
        $isiData = @file_get_contents($turtle);

        if ($isiOntologi === false || $isiData === false) {
            $this->error('Berkas tidak bisa dibaca; tidak ada yang diunggah.');

            return self::INVALID;
        }

        // Baru sekarang dataset boleh disentuh.
        $client = new FusekiClient;

        try {
            $client->clearDefault();

            $client->upload($isiOntologi);
            $client->upload($isiData);
        } catch (FusekiException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Unggahan selesai: ontologi dan data sudah masuk ke Fuseki.');
        $this->line('Ingat: inferensi OWL hanya aktif bila Fuseki dijalankan dengan --config (lewat .\\jena\\start-fuseki.ps1).');

        return self::SUCCESS;
    }
}
