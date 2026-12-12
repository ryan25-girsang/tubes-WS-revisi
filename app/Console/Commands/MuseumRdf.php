<?php

namespace App\Console\Commands;

use App\Rdf\MuseumGraphBuilder;
use Illuminate\Console\Command;

/**
 * Membangun berkas Turtle data museum dari `data/museums.json`.
 *
 * Perintah ini hanya menulis data; aksioma ontologi tetap di
 * `ontology/museum-sumatera.ttl` dan diunggah terpisah ke Fuseki.
 */
class MuseumRdf extends Command
{
    protected $signature = 'museum:rdf {--output= : Lokasi berkas Turtle keluaran}';

    protected $description = 'Bangun data/museum-sumatera.ttl dari data/museums.json';

    public function handle(): int
    {
        $museumPath = $this->jalurData('museum.paths.museums');

        if ($museumPath === null) {
            return self::FAILURE;
        }

        $vocabPath = $this->jalurData('museum.paths.vocabularies');

        if ($vocabPath === null) {
            return self::FAILURE;
        }

        try {
            $builder = MuseumGraphBuilder::fromFiles($museumPath, $vocabPath);

            $graph = $builder->build();
        } catch (\InvalidArgumentException $e) {
            $this->error('Data museum tidak valid: '.$e->getMessage());

            return self::FAILURE;
        } catch (\RuntimeException $e) {
            $this->error('Berkas data tidak dapat dibaca: '.$e->getMessage());

            return self::FAILURE;
        }

        $tujuan = $this->tujuan();

        if ($tujuan === null) {
            return self::FAILURE;
        }

        $isi = '# Museum Sumatera — dibuat '.now()->toDateTimeString()." oleh generator Laravel/EasyRdf\n"
            .$graph->serialise('turtle');

        $galat = $this->tulisAtomik($tujuan, $isi);

        if ($galat !== null) {
            $this->error($galat);

            return self::FAILURE;
        }

        $ringkasan = $builder->summary($graph);

        $this->info('Berkas Turtle ditulis: '.$tujuan);

        $this->table(
            ['Bagian', 'Jumlah'],
            [
                ['Museum', $ringkasan['museum']],
                ['Provinsi', $ringkasan['provinsi']],
                ['Tema', $ringkasan['tema']],
                ['Bab', $ringkasan['bab']],
                ['Pameran', $ringkasan['pameran']],
                ['Foto', $ringkasan['foto']],
                ['Sumber', $ringkasan['sumber']],
                ['Fasilitas', $ringkasan['fasilitas']],
                ['Triple', $ringkasan['triple']],
            ],
        );

        return self::SUCCESS;
    }

    /**
     * Path dari config, atau `null` (setelah mencetak galat) bila kosong.
     *
     * `(string) config(...)` mengubah `null` menjadi string kosong sehingga galatnya
     * berbunyi "Berkas tidak ditemukan: " tanpa menyebut apa pun. Di sini kunci
     * config-nya disebut supaya jelas apa yang belum dikonfigurasi.
     */
    private function jalurData(string $kunci): ?string
    {
        $jalur = config($kunci);

        if (! is_string($jalur) || trim($jalur) === '') {
            $this->error("Path config {$kunci} belum dikonfigurasi; periksa config/museum.php.");

            return null;
        }

        return trim($jalur);
    }

    /**
     * Lokasi keluaran: `--output` bila diberikan, selain itu `config('museum.paths.turtle')`.
     * Direktori induk dibuat bila belum ada supaya perintah tidak gagal pada instalasi baru.
     *
     * Opsi `--output` yang diberikan tetapi kosong adalah galat: memperlakukannya sebagai
     * "tidak diberikan" membuat `--output=""` diam-diam menimpa berkas Turtle default.
     */
    private function tujuan(): ?string
    {
        $output = $this->option('output');

        if ($output !== null && (! is_string($output) || trim($output) === '')) {
            $this->error('Opsi --output diberikan tetapi kosong; tentukan lokasi berkas Turtle.');

            return null;
        }

        if ($output !== null) {
            $tujuan = trim($output);
        } else {
            $jalur = config('museum.paths.turtle');

            if (! is_string($jalur) || trim($jalur) === '') {
                $this->error('Path config museum.paths.turtle belum dikonfigurasi; periksa config/museum.php.');

                return null;
            }

            $tujuan = trim($jalur);
        }

        $direktori = dirname($tujuan);
        if (! is_dir($direktori) && ! @mkdir($direktori, 0755, true) && ! is_dir($direktori)) {
            $this->error('Direktori keluaran tidak dapat dibuat: '.$direktori);

            return null;
        }

        return $tujuan;
    }

    /**
     * Menulis berkas tujuan secara atomik.
     *
     * Isi ditulis ke berkas sementara di direktori yang sama, jumlah byte-nya diperiksa,
     * baru kemudian `rename()` menimpa tujuan akhir. Dengan begitu berkas tujuan lama
     * tidak pernah tersentuh bila penulisan gagal, dan tulis parsial tidak lolos diam-diam.
     *
     * @return string|null Pesan galat berbahasa Indonesia, atau `null` bila berhasil.
     */
    private function tulisAtomik(string $tujuan, string $isi): ?string
    {
        $sementara = $tujuan.'.tmp';

        try {
            $ditulis = $this->tanpaPeringatan(static fn () => file_put_contents($sementara, $isi));
        } catch (\Throwable $e) {
            $this->hapusSementara($sementara);

            return 'Berkas Turtle tidak dapat ditulis: '.$tujuan.' ('.$e->getMessage().')';
        }

        if ($ditulis === false || $ditulis !== strlen($isi)) {
            $this->hapusSementara($sementara);

            return 'Penulisan berkas Turtle tidak lengkap: '.$tujuan
                .' ('.var_export($ditulis, true).' dari '.strlen($isi).' byte)';
        }

        try {
            $this->tanpaPeringatan(static fn () => rename($sementara, $tujuan));
        } catch (\Throwable $e) {
            $this->hapusSementara($sementara);

            return 'Berkas Turtle tidak dapat dipindahkan ke tujuan: '.$tujuan.' ('.$e->getMessage().')';
        }

        return null;
    }

    /**
     * Jalankan operasi berkas dengan peringatan PHP diubah menjadi `ErrorException`,
     * supaya sebab asli (izin ditolak, disk penuh, tujuan direktori) bisa dilaporkan
     * alih-alih ditelan operator `@`.
     *
     * @template T
     *
     * @param  callable(): T  $operasi
     * @return T
     */
    private function tanpaPeringatan(callable $operasi): mixed
    {
        set_error_handler(static function (int $tingkat, string $pesan): never {
            throw new \ErrorException($pesan, 0, $tingkat);
        });

        try {
            return $operasi();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Hapus berkas sementara bila ada; kegagalan menghapus tidak boleh menutupi galat asli.
     */
    private function hapusSementara(string $berkas): void
    {
        if (! is_file($berkas)) {
            return;
        }

        try {
            $this->tanpaPeringatan(static fn () => unlink($berkas));
        } catch (\Throwable) {
            // Biarkan; berkas sementara yang tersisa tidak mengubah pesan galat.
        }
    }
}
