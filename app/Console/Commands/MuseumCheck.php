<?php

namespace App\Console\Commands;

use App\Rdf\Finding;
use App\Rdf\MuseumGraphBuilder;
use App\Rdf\MuseumValidator;
use App\Rdf\OntologyChecker;
use EasyRdf\Exception as EasyRdfException;
use EasyRdf\Graph;
use Illuminate\Console\Command;

/**
 * Memeriksa kualitas `data/museums.json` dan kepatuhan graf datanya terhadap
 * `ontology/museum-sumatera.ttl`.
 *
 * Urutannya sengaja tetap: validasi record mentah dulu, baru graf data dibangun,
 * baru ontologi dibaca. Semua kegagalan I/O dan parse diubah menjadi temuan
 * `level=error` berbahasa Indonesia supaya perintah selalu keluar dengan kode 1,
 * bukan melempar exception dengan stack trace.
 */
class MuseumCheck extends Command
{
    protected $signature = 'museum:check';

    protected $description = 'Periksa kualitas data museum dan kepatuhan ontologi';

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

        $ontologyPath = $this->jalurData('museum.paths.ontology');

        if ($ontologyPath === null) {
            return self::FAILURE;
        }

        $findings = [];
        $diperiksa = 0;

        // Dibaca sekali saja, lalu dipakai bersama oleh validator dan pembangun graf.
        try {
            $records = MuseumGraphBuilder::bacaJson($museumPath);
            $vocab = MuseumGraphBuilder::bacaJson($vocabPath);
        } catch (\RuntimeException $e) {
            $findings[] = new Finding(
                'museum',
                'berkas-data',
                'error',
                'Berkas data tidak dapat dibaca: '.$e->getMessage(),
            );

            return $this->laporkan($diperiksa, $findings);
        }

        $diperiksa = count($records);

        // Bentuk record diperiksa lebih dulu: `MuseumValidator::validateText()` mengetik
        // parameter `array $record`, sehingga satu record skalar membuat PHP melempar
        // `TypeError` — bukan `InvalidArgumentException`/`RuntimeException` — dan perintah
        // crash dengan stack trace sebelum `fromRecords()->build()` sempat menolaknya.
        foreach ($records as $indeks => $record) {
            if (! is_array($record)) {
                $findings[] = new Finding(
                    'museum',
                    'berkas-data',
                    'error',
                    "Record museum pada indeks {$indeks} bukan array; periksa berkas data museum",
                );

                return $this->laporkan($diperiksa, $findings);
            }
        }

        $findings = array_merge($findings, (new MuseumValidator($vocab))->validate($records));

        try {
            $data = MuseumGraphBuilder::fromRecords($records, $vocab)->build();
        } catch (\InvalidArgumentException $e) {
            $findings[] = new Finding(
                'museum',
                'graf-data',
                'error',
                'Data museum tidak valid: '.$e->getMessage(),
            );

            return $this->laporkan($diperiksa, $findings);
        }

        $ontology = $this->bacaOntologi($ontologyPath, $findings);

        if ($ontology !== null) {
            $findings = array_merge($findings, (new OntologyChecker)->check($ontology, $data));
        }

        return $this->laporkan($diperiksa, $findings);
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
     * Baca graf ontologi, atau `null` bila berkasnya bermasalah.
     *
     * `Graph::parseFile()` sengaja tidak dipakai: bila berkasnya tidak ada ia hanya
     * memunculkan PHP Warning lalu mengembalikan graf kosong, sehingga
     * {@see OntologyChecker} melaporkan puluhan `kelas-tak-deklarasi` palsu seolah-olah
     * datanya yang salah. Berkasnya diperiksa eksplisit lebih dulu, dan isinya dibaca
     * sendiri di dalam `try` supaya galatnya tertangkap di sini.
     *
     * @param  array<int, Finding>  $findings
     */
    private function bacaOntologi(string $jalur, array &$findings): ?Graph
    {
        if (! is_file($jalur)) {
            $findings[] = new Finding(
                'ontology',
                'berkas-ontologi',
                'error',
                "Berkas ontologi tidak ditemukan: {$jalur}",
            );

            return null;
        }

        if (! is_readable($jalur)) {
            $findings[] = new Finding(
                'ontology',
                'berkas-ontologi',
                'error',
                "Berkas ontologi tidak dapat dibaca: {$jalur}",
            );

            return null;
        }

        try {
            $isi = @file_get_contents($jalur);

            if ($isi === false) {
                $findings[] = new Finding(
                    'ontology',
                    'berkas-ontologi',
                    'error',
                    "Berkas ontologi tidak dapat dibaca: {$jalur}",
                );

                return null;
            }

            $ontology = new Graph;
            $ontology->parse($isi, 'turtle');

            return $ontology;
        } catch (EasyRdfException $e) {
            $findings[] = new Finding(
                'ontology',
                'berkas-ontologi',
                'error',
                'Berkas ontologi tidak dapat dibaca: '.$e->getMessage(),
            );

            return null;
        }
    }

    /**
     * Cetak ringkasan dan rincian temuan, lalu tentukan exit code.
     *
     * Hanya `level=error` yang membuat perintah gagal; `warning` tetap dicetak
     * sebagai bahan telaah manusia.
     *
     * @param  array<int, Finding>  $findings
     */
    private function laporkan(int $diperiksa, array $findings): int
    {
        $error = 0;
        $warning = 0;

        foreach ($findings as $finding) {
            if ($finding->level === 'error') {
                $error++;
            } elseif ($finding->level === 'warning') {
                $warning++;
            }
        }

        $this->line("Diperiksa {$diperiksa} museum");
        $this->line("error: {$error}");
        $this->line("warning: {$warning}");

        foreach ($findings as $finding) {
            $this->line((string) $finding);
        }

        return $error > 0 ? self::FAILURE : self::SUCCESS;
    }
}
