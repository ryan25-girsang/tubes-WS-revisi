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
        $update = $this->teksConfig('museum.fuseki.update');
        $data = $this->teksConfig('museum.fuseki.data');

        if (trim($update) === '' || trim($data) === '') {
            $this->error('Endpoint Fuseki belum diisi: periksa FUSEKI_UPDATE_ENDPOINT dan FUSEKI_DATA_ENDPOINT.');

            return self::INVALID;
        }

        // Langkah 2 — keberadaan dan keterbacaan KEDUA berkas. Berkas ontologi
        // diperiksa juga: `upload()` bertipe `string`, jadi `file_get_contents()`
        // yang mengembalikan `false` akan menjadi string kosong dan terkirim sebagai
        // body kosong tanpa melempar apa pun — perintah tampak sukses padahal
        // ontologi tidak terunggah.
        //
        // Path di-trim sekali di sini dan nilai ter-trim itu yang dipakai untuk
        // semua pemeriksaan, pembacaan, dan pesan. Tanpa itu, path berisi spasi di
        // ujungnya ditolak `is_file()` (nilai mentah) sementara pesan galatnya
        // mencetak spasi tak terlihat — tidak konsisten dengan
        // `FusekiClient::pastikanEndpoint()` yang men-trim dan memakai nilai ter-trim.
        $ontologi = trim($this->teksConfig('museum.paths.ontology'));
        $turtle = trim($this->teksConfig('museum.paths.turtle'));

        if ($ontologi === '' || ! is_file($ontologi) || ! is_readable($ontologi)) {
            $this->error("Berkas ontologi tidak ditemukan atau tidak bisa dibaca: {$ontologi}");

            return self::INVALID;
        }

        if ($turtle === '' || ! is_file($turtle) || ! is_readable($turtle)) {
            $this->error("Berkas Turtle belum ada atau tidak bisa dibaca: {$turtle}");
            $this->line('Jalankan dulu: php artisan museum:rdf');

            return self::INVALID;
        }

        // Langkah 3 — baca isi keduanya sebelum menyentuh Fuseki, dan tolak `false`
        // secara eksplisit (jangan bergantung pada koersi tipe). Peringatan PHP
        // ditekan supaya kegagalan baca tidak keluar sebagai stack trace; kegagalan
        // tetap terdeteksi lewat nilai `false`. Kedua berkas dibaca terpisah supaya
        // pesan galat menyebut berkas mana yang gagal.
        $isiOntologi = @file_get_contents($ontologi);

        if ($isiOntologi === false) {
            $this->error("Berkas ontologi tidak bisa dibaca; tidak ada yang diunggah: {$ontologi}");

            return self::INVALID;
        }

        $isiData = @file_get_contents($turtle);

        if ($isiData === false) {
            $this->error("Berkas Turtle tidak bisa dibaca; tidak ada yang diunggah: {$turtle}");

            return self::INVALID;
        }

        // Langkah 3b — berkas kosong. `is_file()` dan `is_readable()` sama-sama
        // meloloskannya, dan `file_get_contents()` mengembalikan string kosong
        // (bukan `false`), jadi tanpa pemeriksaan ini perintah mengirim body
        // kosong ke Fuseki lalu mencetak sukses. Untuk ontologi akibatnya paling
        // parah: dataset sudah dikosongkan, ontologi tidak terunggah, dan data
        // masuk tanpa deklarasi kelas/properti. `trim()` dipakai karena berkas
        // berisi spasi/baris baru saja sama tidak bergunanya bagi Fuseki.
        if (trim($isiOntologi) === '') {
            $this->error("Berkas ontologi kosong: {$ontologi}");

            return self::INVALID;
        }

        if (trim($isiData) === '') {
            $this->error("Berkas Turtle kosong: {$turtle}");
            $this->line('Jalankan dulu: php artisan museum:rdf');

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

        // Ukuran yang benar-benar terkirim ikut dicetak supaya pengguna bisa
        // membandingkannya dengan ukuran berkas di disk.
        $this->info(sprintf(
            'Unggahan selesai: ontologi (%s byte) dan data (%s byte) sudah masuk ke Fuseki.',
            number_format(strlen($isiOntologi), 0, ',', '.'),
            number_format(strlen($isiData), 0, ',', '.'),
        ));
        $this->line('Ingat: inferensi OWL hanya aktif bila Fuseki dijalankan dengan --config (lewat .\\jena\\start-fuseki.ps1).');

        return self::SUCCESS;
    }

    /**
     * Baca nilai konfigurasi sebagai string tanpa memicu `ErrorException`.
     *
     * `config()` bisa berisi array (mis. `.env` salah bentuk atau config di-override
     * di test). `(string) ['a', 'b']` memicu "Array to string conversion" yang
     * **tidak** tertangkap `catch (FusekiException)`, sehingga stack trace bocor
     * sebelum ada request. Nilai non-string diperlakukan sebagai "belum diisi",
     * sehingga jalur yang sudah ada (exit 2) yang menanganinya.
     */
    private function teksConfig(string $kunci): string
    {
        $nilai = config($kunci);

        return is_string($nilai) ? $nilai : '';
    }
}
