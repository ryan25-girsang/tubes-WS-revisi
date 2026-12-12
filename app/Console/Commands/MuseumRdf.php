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
        try {
            $builder = MuseumGraphBuilder::fromFiles(
                (string) config('museum.paths.museums'),
                (string) config('museum.paths.vocabularies'),
            );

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

        if (@file_put_contents($tujuan, $isi) === false) {
            $this->error('Berkas Turtle tidak dapat ditulis: '.$tujuan);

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
     * Lokasi keluaran: `--output` bila diberikan, selain itu `config('museum.paths.turtle')`.
     * Direktori induk dibuat bila belum ada supaya perintah tidak gagal pada instalasi baru.
     */
    private function tujuan(): ?string
    {
        $output = $this->option('output');
        $tujuan = is_string($output) && trim($output) !== ''
            ? trim($output)
            : (string) config('museum.paths.turtle');

        if ($tujuan === '') {
            $this->error('Lokasi berkas Turtle keluaran tidak ditentukan.');

            return null;
        }

        $direktori = dirname($tujuan);
        if (! is_dir($direktori) && ! @mkdir($direktori, 0755, true) && ! is_dir($direktori)) {
            $this->error('Direktori keluaran tidak dapat dibuat: '.$direktori);

            return null;
        }

        return $tujuan;
    }
}
