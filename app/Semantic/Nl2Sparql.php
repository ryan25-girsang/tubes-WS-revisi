<?php

namespace App\Semantic;

class Nl2Sparql
{
    public const SDP = 'https://museumsumatera.id/ontology#';
    public const RES = 'https://museumsumatera.id/resource/';

    public const PREFIXES = <<<'SPARQL'
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX res:  <https://museumsumatera.id/resource/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX xsd:  <http://www.w3.org/2001/XMLSchema#>
SPARQL;

    public const MAX_LIMIT = 50;

    private const KELAS = [
        'Museum',
        'StateMuseum',
        'SiteMuseum',
        'PrivateMuseum',
        'Province',
        'City',
        'Theme',
        'Era',
        'Chapter',
        'Collection',
        'Person',
        'Founder',
        'Curator',
        'Facility',
        'HeritageStatus',
        'Exhibit',
        'Image',
        'ImageDetail',
        'Source',
    ];

    private const OBJECT_PROPERTIES = [
        'locatedInProvince',
        'locatedInCity',
        'partOfProvince',
        'hasTheme',
        'hasEra',
        'chapter',
        'hasImage',
        'imageOfMuseum',
        'imageDetail',
        'hasExhibit',
        'exhibitOfMuseum',
        'hasSource',
        'sourceOfMuseum',
        'hasCollection',
        'collectionOfMuseum',
        'hasFacility',
        'facilityOfMuseum',
        'hasFounder',
        'founderOfMuseum',
        'hasCurator',
        'namedAfter',
        'isNamesakeOfMuseum',
        'heritageStatusOf',
        'isHeritageStatusOf',
        'relatedMuseum',
    ];

    private const DATA_PROPERTIES = [
        'name',
        'establishedYear',
        'description',
        'address',
        'latitude',
        'longitude',
        'admissionNote',
        'verificationStatus',
        'history',
        'officialUrl',
        'governingBody',
        'openingHours',
        'chapterIndex',
        'chapterTitle',
        'collectionCategory',
        'collectionSize',
        'exhibitIndex',
        'exhibitTitle',
        'exhibitDescription',
        'exhibitPeriod',
        'exhibitOrigin',
        'exhibitMaterial',
        'exhibitHighlight',
        'imageIndex',
        'imageUrl',
        'imageAlt',
        'imageCaption',
        'imageTitle',
        'imageBackground',
        'imagePeriod',
        'imageCredit',
        'imageLicense',
        'imageLicenseUrl',
        'imageSource',
        'detailIndex',
        'detailText',
        'sourceIndex',
        'sourceLabel',
        'sourceUrl',
        'facilityName',
        'personName',
        'heritageLabel',
    ];

    private const LABEL_POLA = [
        1 => 'Museum di provinsi',
        2 => 'Museum bertema',
        3 => 'Jumlah museum per provinsi',
        4 => 'Provinsi dengan museum terbanyak',
        5 => 'Tahun berdiri museum',
        6 => 'Museum terkait',
    ];

    private const SINGKATAN = [
        'thn' => 'tahun',
        'brp' => 'berapa',
        'kpn' => 'kapan',
        'yg' => 'yang',
        'dgn' => 'dengan',
        'jml' => 'jumlah',
        'jmlh' => 'jumlah',
        'prov' => 'provinsi',
        'tgl' => 'tanggal',
    ];

    private const PANJANG_MIN_FUZZY = 5;

    private array $kosakata;

    public function __construct()
    {
        $this->kosakata = array_merge(
            array_map(fn(string $k): string => self::SDP . $k, self::KELAS),
            array_map(fn(string $p): string => self::SDP . $p, self::OBJECT_PROPERTIES),
            array_map(fn(string $p): string => self::SDP . $p, self::DATA_PROPERTIES),
        );
    }

    public function jawab(string $pertanyaan, callable $run): array
    {
        $pertanyaan = trim($pertanyaan);

        if ($pertanyaan === '') {
            return $this->kosong($pertanyaan, 'Tulis pertanyaan terlebih dahulu.');
        }

        $intent = $this->bacaIntent($pertanyaan);

        if ($intent === null) {
            $pesan = $this->adalahFilterTahun($pertanyaan)
                ? $this->pesanFilterTahun()
                : $this->pesanBelumDikenali();

            return $this->kosong($pertanyaan, $pesan);
        }

        $jangkar = null;
        if ($intent['jenisEntitas'] !== null) {
            $jangkar = $this->cariEntitas($pertanyaan, $run, $intent['jenisEntitas']);
        }

        $query = $this->rakitQuery($intent, $jangkar);
        $cek = $this->periksa($query);

        if (! $cek['lolos']) {
            return [
                'pertanyaan' => $pertanyaan,
                'pola' => $intent['pola'],
                'polaLabel' => self::LABEL_POLA[$intent['pola']],
                'query' => $query,
                'lolos' => false,
                'pesan' => $cek['pesan'],
                'jawaban' => 'Query ditolak oleh guard (' . $cek['pesan'] . ').',
                'sumber' => [],
                'baris' => [],
                'kolom' => [],
                'tautan' => [],
            ];
        }

        $baris = $run($query);
        [$jawaban, $sumber] = $this->verbalisasi($intent, $jangkar, $baris);

        return [
            'pertanyaan' => $pertanyaan,
            'pola' => $intent['pola'],
            'polaLabel' => self::LABEL_POLA[$intent['pola']],
            'query' => $query,
            'lolos' => true,
            'pesan' => 'ok',
            'jawaban' => $jawaban,
            'sumber' => $sumber,
            'baris' => $baris,
            'kolom' => $this->kolomTampil($baris),
            'tautan' => $this->kumpulkanTautan($jangkar, $baris),
        ];
    }

    private function kolomTampil(array $baris): array
    {
        $kolom = array_keys($baris[0] ?? []);

        return array_values(array_filter($kolom, function (string $satu) use ($baris): bool {
            foreach ($baris as $b) {
                $nilai = $b[$satu] ?? null;

                if (! is_string($nilai) || ! $this->iriAman($nilai)) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function kumpulkanTautan(?array $jangkar, array $baris): array
    {
        $tautan = [];

        $tambah = function (?string $iri, ?string $label) use (&$tautan): void {
            if (! is_string($iri) || ! is_string($label) || $label === '') {
                return;
            }

            $slug = $this->slugMuseum($iri);
            if ($slug === null) {
                return;
            }

            $tautan[$label] = $slug;
        };

        $tambah($jangkar['iri'] ?? null, $jangkar['label'] ?? null);

        foreach ($baris as $b) {
            if (! is_array($b)) {
                continue;
            }

            foreach ($b as $nama => $nilai) {
                if (! is_string($nilai) || ! str_starts_with($nilai, self::RES . 'museum/')) {
                    continue;
                }

                $tambah($nilai, $this->labelUntuk($b, $nama));
            }
        }

        return $tautan;
    }

    private function labelUntuk(array $baris, string $kolomIri): ?string
    {
        $nama = $baris['nama'] ?? null;
        if (is_string($nama) && $nama !== '') {
            return $nama;
        }

        foreach ($baris as $kunci => $nilai) {
            if ($kunci !== $kolomIri && is_string($nilai) && $nilai !== '' && ! $this->iriAman($nilai)) {
                return $nilai;
            }
        }

        return null;
    }

    private function slugMuseum(string $iri): ?string
    {
        $awalan = self::RES . 'museum/';

        if (! str_starts_with($iri, $awalan)) {
            return null;
        }

        $slug = substr($iri, strlen($awalan));

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            return null;
        }

        return $slug;
    }

    public function bacaIntent(string $pertanyaan): ?array
    {
        $asli = preg_replace('/\s+/', ' ', trim($pertanyaan)) ?? trim($pertanyaan);
        $asli = rtrim($asli, "?.! ");
        $asli = $this->normalisasiSingkatan($asli);
        $t = mb_strtolower($asli);

        if ($this->mengandungKata($t, ['terbanyak']) && $this->mengandungKata($t, ['provinsi'])) {
            return ['pola' => 4, 'jenisEntitas' => null, 'kata' => ''];
        }

        if (
            $this->mengandungKata($t, ['provinsi'])
            && (str_contains($t, 'per provinsi') || str_contains($t, 'tiap provinsi'))
        ) {
            return ['pola' => 3, 'jenisEntitas' => null, 'kata' => ''];
        }

        if ($this->mengandungKata($t, ['terkait'])) {
            $kata = '';
            if (preg_match('/\bterkait(?:\s+dengan)?\s+(.+)$/iu', $asli, $m) === 1) {
                $kata = trim($m[1]);
            }

            return ['pola' => 6, 'jenisEntitas' => 'museum', 'kata' => $kata];
        }

        if ($this->adalahFilterTahun($t)) {
            return null;
        }

        if (
            $this->mengandungKata($t, ['berdiri', 'didirikan', 'diresmikan'])
            && $this->mengandungKata($t, ['kapan', 'tahun'])
        ) {
            $kata = '';
            if (preg_match('/(?:kapan|tahun)\s+(.+?)\s+(?:berdiri|didirikan|diresmikan)/iu', $asli, $m) === 1) {
                $kata = trim($m[1]);
            } elseif (preg_match('/\b(?:berdiri|didirikan|diresmikan)(?:nya)?\s+(.+)$/iu', $asli, $m) === 1) {
                $kata = trim($m[1]);
            }

            return ['pola' => 5, 'jenisEntitas' => 'museum', 'kata' => $kata];
        }

        if ($this->mengandungKata($t, ['tema', 'bertema'])) {
            $kata = '';
            if (preg_match('/\b(?:bertema|tema)\s+(.+)$/iu', $asli, $m) === 1) {
                $kata = trim($m[1]);
            }

            return ['pola' => 2, 'jenisEntitas' => 'tema', 'kata' => $kata];
        }

        if ($this->mengandungKata($t, ['museum']) && preg_match('/\bdi\b/u', $t) === 1) {
            $kata = '';
            if (preg_match('/\bdi\s+(.+)$/iu', $asli, $m) === 1) {
                $kata = trim($m[1]);
            }

            if (preg_match('/^provinsi\s+/iu', $kata) === 1) {
                $kata = trim(preg_replace('/^provinsi\s+/iu', '', $kata));
            }

            return ['pola' => 1, 'jenisEntitas' => 'provinsi', 'kata' => $kata];
        }

        return null;
    }

    private function normalisasiSingkatan(string $teks): string
    {
        return preg_replace_callback(
            '/\b\p{L}+\b/u',
            fn(array $m): string => self::SINGKATAN[mb_strtolower($m[0])] ?? $m[0],
            $teks,
        ) ?? $teks;
    }

    private function token(string $teks): array
    {
        $token = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($teks), -1, PREG_SPLIT_NO_EMPTY);

        return $token === false ? [] : $token;
    }

    private function cocokKata(string $kata, string $kunci): bool
    {
        if ($kata === $kunci) {
            return true;
        }

        if (mb_strlen($kunci) < self::PANJANG_MIN_FUZZY) {
            return false;
        }

        if (abs(mb_strlen($kata) - mb_strlen($kunci)) > 1) {
            return false;
        }

        return $this->damerau($kata, $kunci) <= 1;
    }

    private function damerau(string $a, string $b): int
    {
        $panjangA = mb_strlen($a);
        $panjangB = mb_strlen($b);

        if ($panjangA === 0) {
            return $panjangB;
        }

        if ($panjangB === 0) {
            return $panjangA;
        }

        $hurufA = mb_str_split($a);
        $hurufB = mb_str_split($b);

        $d = [];
        for ($i = 0; $i <= $panjangA; $i++) {
            $d[$i] = [$i];
        }
        for ($j = 0; $j <= $panjangB; $j++) {
            $d[0][$j] = $j;
        }

        for ($i = 1; $i <= $panjangA; $i++) {
            for ($j = 1; $j <= $panjangB; $j++) {
                $biaya = $hurufA[$i - 1] === $hurufB[$j - 1] ? 0 : 1;

                $d[$i][$j] = min(
                    $d[$i - 1][$j] + 1,
                    $d[$i][$j - 1] + 1,
                    $d[$i - 1][$j - 1] + $biaya,
                );

                if (
                    $i > 1 && $j > 1
                    && $hurufA[$i - 1] === $hurufB[$j - 2]
                    && $hurufA[$i - 2] === $hurufB[$j - 1]
                ) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $d[$panjangA][$panjangB];
    }

    private function mengandungKata(string $teks, array $kandidat): bool
    {
        $token = $this->token($teks);

        foreach ($kandidat as $kunci) {
            foreach ($token as $kata) {
                if ($this->cocokKata($kata, $kunci)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function cariEntitas(string $pertanyaan, callable $run, string $jenis): ?array
    {
        $kelas = match ($jenis) {
            'museum' => 'Museum',
            'provinsi' => 'Province',
            'tema' => 'Theme',
            default => null,
        };

        if ($kelas === null) {
            return null;
        }

        $query = self::PREFIXES . "\n"
            . "SELECT DISTINCT ?iri ?label WHERE {\n"
            . "  ?iri a sdp:{$kelas} .\n"
            . $this->labelPattern('?iri', 'label')
            . "}\n"
            . 'LIMIT ' . self::MAX_LIMIT;

        $baris = $run($query);
        $teks = mb_strtolower($pertanyaan);

        $calon = [];
        foreach ($baris as $row) {
            $iri = $row['iri'] ?? '';
            $label = $row['label'] ?? '';
            if (! is_string($iri) || ! is_string($label)) {
                continue;
            }
            if ($iri === '' || $label === '' || ! $this->iriAman($iri)) {
                continue;
            }
            if (str_contains($teks, mb_strtolower($label))) {
                $calon[] = ['iri' => $iri, 'label' => $label, 'jenis' => $jenis];
            }
        }

        if ($calon === []) {
            return $this->cariEntitasFuzzy($teks, $baris, $jenis);
        }

        usort($calon, fn(array $a, array $b): int => strlen($b['label']) <=> strlen($a['label']));

        return $calon[0];
    }

    private function cariEntitasFuzzy(string $teks, array $baris, string $jenis): ?array
    {
        $token = $this->token($teks);
        $jumlahToken = count($token);
        $terbaik = null;
        $jarakTerbaik = PHP_INT_MAX;

        foreach ($baris as $row) {
            $iri = $row['iri'] ?? '';
            $label = $row['label'] ?? '';
            if (! is_string($iri) || ! is_string($label)) {
                continue;
            }
            if ($iri === '' || $label === '' || ! $this->iriAman($iri)) {
                continue;
            }

            $tokenLabel = $this->token($label);
            $panjang = count($tokenLabel);
            if ($panjang === 0 || $panjang > $jumlahToken) {
                continue;
            }

            $jarak = $this->jarakJendela($token, $tokenLabel);
            if ($jarak === null) {
                continue;
            }

            $ambang = max(1, (int) floor($panjang / 3));
            if ($jarak > $ambang) {
                continue;
            }

            if ($jarak < $jarakTerbaik) {
                $jarakTerbaik = $jarak;
                $terbaik = ['iri' => $iri, 'label' => $label, 'jenis' => $jenis];
            }
        }

        return $terbaik;
    }

    private function jarakJendela(array $token, array $tokenLabel): ?int
    {
        $panjang = count($tokenLabel);
        $jumlah = count($token);
        $terkecil = null;

        for ($i = 0; $i + $panjang <= $jumlah; $i++) {
            $jendela = array_slice($token, $i, $panjang);
            $jarak = 0;

            for ($j = 0; $j < $panjang; $j++) {
                $jarak += $this->damerau($jendela[$j], $tokenLabel[$j]);
            }

            $terkecil = $terkecil === null ? $jarak : min($terkecil, $jarak);
        }

        return $terkecil;
    }

    public function rakitQuery(array $intent, ?array $jangkar): string
    {
        $limit = self::MAX_LIMIT;
        $kata = $this->escapeLiteral($intent['kata']);
        $label = $this->escapeLiteral($jangkar['label'] ?? $intent['kata']);
        $iri = $jangkar['iri'] ?? null;

        if (! is_string($iri) || ! $this->iriAman($iri)) {
            $iri = null;
        }

        return match ($intent['pola']) {
            1 => $this->queryMuseumDiProvinsi($label, $limit),
            2 => $this->queryMuseumBertema($label, $limit),
            3 => $this->queryJumlahPerProvinsi($limit),
            4 => $this->queryProvinsiTerbanyak(),
            5 => $iri !== null
                ? $this->queryTahunBerdiriIri($iri, $limit)
                : $this->queryTahunBerdiriLabel($kata, $limit),
            6 => $iri !== null
                ? $this->queryMuseumTerkaitIri($iri, $limit)
                : $this->queryMuseumTerkaitLabel($kata, $limit),
            default => '',
        };
    }

    private function labelPattern(string $node, string $variabel): string
    {
        return "  OPTIONAL { {$node} rdfs:label ?{$variabel}Rdfs . }\n"
            . "  OPTIONAL { {$node} sdp:name ?{$variabel}Sdp . }\n"
            . "  BIND(COALESCE(?{$variabel}Rdfs, ?{$variabel}Sdp) AS ?{$variabel})\n";
    }

    private function queryMuseumDiProvinsi(string $provinsi, int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT DISTINCT ?museum ?nama ?kota ?provinsi WHERE {\n"
            . "  ?museum a sdp:Museum .\n"
            . $this->labelPattern('?museum', 'nama')
            . "  OPTIONAL {\n"
            . "    ?museum sdp:locatedInCity ?kotaNode .\n"
            . $this->indent($this->labelPattern('?kotaNode', 'kota'), 4)
            . "  }\n"
            . "  ?museum sdp:locatedInProvince ?provNode .\n"
            . $this->labelPattern('?provNode', 'provinsi')
            . "  FILTER(LCASE(STR(?provinsi)) = LCASE(\"{$provinsi}\"))\n"
            . "}\n"
            . "ORDER BY LCASE(STR(?nama))\n"
            . "LIMIT {$limit}";
    }

    private function queryMuseumBertema(string $tema, int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT DISTINCT ?museum ?nama WHERE {\n"
            . "  ?museum a sdp:Museum .\n"
            . $this->labelPattern('?museum', 'nama')
            . "  ?museum sdp:hasTheme ?temaNode .\n"
            . $this->labelPattern('?temaNode', 'tema')
            . "  FILTER(LCASE(STR(?tema)) = LCASE(\"{$tema}\"))\n"
            . "}\n"
            . "ORDER BY LCASE(STR(?nama))\n"
            . "LIMIT {$limit}";
    }

    private function queryJumlahPerProvinsi(int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT ?provinsi (COUNT(DISTINCT ?museum) AS ?jumlah) WHERE {\n"
            . "  ?museum a sdp:Museum .\n"
            . "  ?museum sdp:locatedInProvince ?provNode .\n"
            . $this->labelPattern('?provNode', 'provinsi')
            . "  FILTER(BOUND(?provinsi))\n"
            . "}\n"
            . "GROUP BY ?provinsi\n"
            . "ORDER BY LCASE(STR(?provinsi))\n"
            . "LIMIT {$limit}";
    }

    private function queryProvinsiTerbanyak(): string
    {
        return self::PREFIXES . "\n"
            . "SELECT ?provinsi (COUNT(DISTINCT ?museum) AS ?jumlah) WHERE {\n"
            . "  ?museum a sdp:Museum .\n"
            . "  ?museum sdp:locatedInProvince ?provNode .\n"
            . $this->labelPattern('?provNode', 'provinsi')
            . "  FILTER(BOUND(?provinsi))\n"
            . "}\n"
            . "GROUP BY ?provinsi\n"
            . "ORDER BY DESC(?jumlah) LCASE(STR(?provinsi))\n"
            . 'LIMIT 1';
    }

    private function queryTahunBerdiriIri(string $iri, int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT ?nama ?tahun WHERE {\n"
            . "  BIND(<{$iri}> AS ?museum)\n"
            . $this->labelPattern('?museum', 'nama')
            . "  OPTIONAL { ?museum sdp:establishedYear ?tahun . }\n"
            . "}\n"
            . "LIMIT {$limit}";
    }

    private function queryTahunBerdiriLabel(string $nama, int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT ?nama ?tahun WHERE {\n"
            . "  ?museum a sdp:Museum .\n"
            . $this->labelPattern('?museum', 'nama')
            . "  FILTER(LCASE(STR(?nama)) = LCASE(\"{$nama}\"))\n"
            . "  OPTIONAL { ?museum sdp:establishedYear ?tahun . }\n"
            . "}\n"
            . "LIMIT {$limit}";
    }

    private function queryMuseumTerkaitIri(string $iri, int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT ?terkait ?nama WHERE {\n"
            . "  <{$iri}> sdp:relatedMuseum ?terkait .\n"
            . $this->labelPattern('?terkait', 'nama')
            . "}\n"
            . "ORDER BY LCASE(STR(?nama))\n"
            . "LIMIT {$limit}";
    }

    private function queryMuseumTerkaitLabel(string $nama, int $limit): string
    {
        return self::PREFIXES . "\n"
            . "SELECT ?terkait ?nama WHERE {\n"
            . "  ?asal a sdp:Museum .\n"
            . $this->labelPattern('?asal', 'asalLabel')
            . "  FILTER(LCASE(STR(?asalLabel)) = LCASE(\"{$nama}\"))\n"
            . "  ?asal sdp:relatedMuseum ?terkait .\n"
            . $this->labelPattern('?terkait', 'nama')
            . "}\n"
            . "ORDER BY LCASE(STR(?nama))\n"
            . "LIMIT {$limit}";
    }

    private function indent(string $teks, int $spasi): string
    {
        $awalan = str_repeat(' ', $spasi);
        $baris = array_filter(explode("\n", $teks), fn(string $b): bool => $b !== '');

        return implode("\n", array_map(fn(string $b): string => $awalan . $b, $baris)) . "\n";
    }

    private function escapeLiteral(string $teks): string
    {
        $teks = str_replace(
            ['\\', '"', '{', '}', "\r", "\n", "\t"],
            ['', '', '', '', ' ', ' ', ' '],
            $teks,
        );

        return trim($teks);
    }

    private function iriAman(string $iri): bool
    {
        return preg_match('/^https?:\/\/[^\s<>"{}|\\\\^`]+$/u', $iri) === 1;
    }

    public function periksa(string $query): array
    {
        $q = trim($query);

        if ($q === '') {
            return ['lolos' => false, 'pesan' => 'query kosong'];
        }

        if (preg_match('/^\s*(?:PREFIX\s+[^\n]*\n\s*)*SELECT\b/i', $q) !== 1) {
            return ['lolos' => false, 'pesan' => 'hanya SELECT yang diizinkan'];
        }

        if (preg_match('/\b(?:INSERT|DELETE|DROP|CLEAR|LOAD|CREATE|CONSTRUCT|DESCRIBE|ADD|MOVE|COPY)\b/i', $q) === 1) {
            return ['lolos' => false, 'pesan' => 'hanya SELECT yang diizinkan'];
        }

        if (preg_match('/\bLIMIT\s+(\d+)\b/i', $q, $m) !== 1) {
            return ['lolos' => false, 'pesan' => 'wajib LIMIT <= ' . self::MAX_LIMIT];
        }

        if ((int) $m[1] > self::MAX_LIMIT) {
            return ['lolos' => false, 'pesan' => 'LIMIT ' . $m[1] . ' melebihi batas ' . self::MAX_LIMIT];
        }

        if (substr_count($q, '{') !== substr_count($q, '}')) {
            return ['lolos' => false, 'pesan' => 'kurung kurawal tidak seimbang'];
        }

        $asing = $this->iriAsing($q);
        if ($asing !== []) {
            return ['lolos' => false, 'pesan' => 'IRI tidak dikenal: ' . implode(', ', $asing)];
        }

        return ['lolos' => true, 'pesan' => 'ok'];
    }

    private function iriAsing(string $query): array
    {
        $badan = implode("\n", array_filter(
            explode("\n", $query),
            fn(string $baris): bool => preg_match('/^\s*PREFIX\b/i', $baris) !== 1,
        ));

        $asing = [];

        if (preg_match_all('/<([^>\s]+)>/', $badan, $m) > 0) {
            foreach ($m[1] as $iri) {
                if (str_starts_with($iri, self::SDP) && ! in_array($iri, $this->kosakata, true)) {
                    $asing[] = $iri;
                }
            }
        }

        if (preg_match_all('/\bsdp:([A-Za-z][\w-]*)/', $badan, $m) > 0) {
            foreach ($m[1] as $nama) {
                if (! in_array(self::SDP . $nama, $this->kosakata, true)) {
                    $asing[] = 'sdp:' . $nama;
                }
            }
        }

        return array_values(array_unique($asing));
    }

    private function verbalisasi(array $intent, ?array $jangkar, array $baris): array
    {
        $sumber = $this->kumpulkanSumber($baris);

        if ($baris === []) {
            return [$this->pesanKosong($intent, $jangkar), $sumber];
        }

        $teks = match ($intent['pola']) {
            1 => $this->jawabDaftarMuseum($baris, 'di provinsi ' . ($jangkar['label'] ?? $intent['kata'])),
            2 => $this->jawabDaftarMuseum($baris, 'bertema ' . ($jangkar['label'] ?? $intent['kata'])),
            3 => $this->jawabJumlahPerProvinsi($baris),
            4 => $this->jawabProvinsiTerbanyak($baris),
            5 => $this->jawabTahunBerdiri($baris),
            6 => $this->jawabMuseumTerkait($baris, $jangkar),
            default => 'Data ditemukan.',
        };

        return [$teks, $sumber];
    }

    private function jawabDaftarMuseum(array $baris, string $keterangan): string
    {
        $nama = array_values(array_filter(array_map(
            fn(array $b): string => (string) ($b['nama'] ?? ''),
            $baris,
        )));

        $jumlah = count($nama);
        $tampil = array_slice($nama, 0, 10);
        $sisa = $jumlah - count($tampil);

        $teks = "Ditemukan {$jumlah} museum {$keterangan}: " . implode('; ', $tampil);
        $teks .= $sisa > 0 ? "; dan {$sisa} lainnya." : '.';

        return $teks;
    }

    private function jawabJumlahPerProvinsi(array $baris): string
    {
        $bagian = [];
        $total = 0;

        foreach ($baris as $b) {
            $provinsi = (string) ($b['provinsi'] ?? '-');
            $jumlah = (int) ($b['jumlah'] ?? 0);
            $total += $jumlah;
            $bagian[] = "{$provinsi} {$jumlah}";
        }

        return 'Jumlah museum per provinsi (' . count($baris) . ' provinsi, total ' . $total
            . ' museum): ' . implode('; ', $bagian) . '.';
    }

    private function jawabProvinsiTerbanyak(array $baris): string
    {
        $b = $baris[0];
        $provinsi = (string) ($b['provinsi'] ?? '-');
        $jumlah = (string) ($b['jumlah'] ?? '-');

        return "Provinsi dengan museum terbanyak: {$provinsi} dengan {$jumlah} museum.";
    }

    private function jawabTahunBerdiri(array $baris): string
    {
        $b = $baris[0];
        $nama = (string) ($b['nama'] ?? 'Museum tersebut');
        $tahun = trim((string) ($b['tahun'] ?? ''));

        if ($tahun === '') {
            return "Tahun berdiri {$nama} tidak tercatat di graf.";
        }

        return "{$nama} berdiri tahun {$tahun}.";
    }

    private function jawabMuseumTerkait(array $baris, ?array $jangkar): string
    {
        $nama = array_values(array_filter(array_map(
            fn(array $b): string => (string) ($b['nama'] ?? ''),
            $baris,
        )));

        $asal = $jangkar['label'] ?? 'museum tersebut';

        return "Museum yang terkait dengan {$asal} (relasi eksplisit): " . implode('; ', $nama) . '.';
    }

    private function pesanKosong(array $intent, ?array $jangkar): string
    {
        if ($intent['pola'] === 6 && $jangkar !== null) {
            $asal = $jangkar['label'];

            return "Relasi eksplisit untuk {$asal} tidak ada di graf. "
                . 'Relasi eksplisit hanya tersedia untuk Museum Negeri Jambi dan Museum Siginjai.';
        }

        return 'Tidak ditemukan di graf.';
    }

    private function kumpulkanSumber(array $baris): array
    {
        $sumber = [];

        foreach ($baris as $b) {
            foreach ($b as $nilai) {
                if (is_string($nilai) && str_starts_with($nilai, self::RES)) {
                    $sumber[$nilai] = true;
                }
            }
        }

        $daftar = array_keys($sumber);
        sort($daftar);

        return $daftar;
    }

    private function adalahFilterTahun(string $pertanyaan): bool
    {
        $t = mb_strtolower($pertanyaan);

        return preg_match('/\b(?:berdiri|didirikan|diresmikan)\b.{0,60}?\btahun\s+\d{3,4}\b/iu', $t) === 1
            || preg_match('/\b(?:berdiri|didirikan|diresmikan)\s+\d{3,4}\b/iu', $t) === 1;
    }

    private function pesanFilterTahun(): string
    {
        return implode("\n", [
            'Pertanyaan yang memfilter museum berdasarkan tahun berdiri belum didukung.',
            'Graf memang menyimpan tahun berdiri, tetapi sistem belum punya pola untuk menyaringnya.',
            'Coba bentuk yang dikenali, misalnya:',
            '- kapan <nama museum> berdiri',
        ]);
    }

    private function pesanBelumDikenali(): string
    {
        return implode("\n", [
            'Bentuk pertanyaan ini belum dikenali.',
            'Coba salah satu:',
            '- museum di <nama provinsi>',
            '- museum tema <nama tema>',
            '- jumlah museum per provinsi',
            '- provinsi dengan museum terbanyak',
            '- kapan <nama museum> berdiri',
            '- museum yang terkait dengan <nama museum>',
        ]);
    }

    private function kosong(string $pertanyaan, string $pesan): array
    {
        return [
            'pertanyaan' => $pertanyaan,
            'pola' => null,
            'polaLabel' => null,
            'query' => '',
            'lolos' => false,
            'pesan' => 'belum dikenali',
            'jawaban' => $pesan,
            'sumber' => [],
            'baris' => [],
            'kolom' => [],
            'tautan' => [],
        ];
    }
}