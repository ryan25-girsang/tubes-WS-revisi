<?php

namespace App\Rdf;

use EasyRdf\Graph;

/**
 * Memeriksa kepatuhan graf data terhadap graf ontologi.
 *
 * Enam aturan dijalankan berurutan dan setiap pelanggaran dikembalikan sebagai
 * {@see Finding}: `slug` berisi nama lokal entitas yang bermasalah — kecuali
 * aturan `domain-range-dilanggar` yang memakai jalur resource agar tiap node
 * galeri tetap terbedakan — dan `field` berisi nama aturan (`domain-range`,
 * `makna-ganda`, `kelas-tak-deklarasi`, `properti-tak-deklarasi`, `disjoint`,
 * `subkelas-kosong`, `domain-range-dilanggar`).
 *
 * Graf disusur lewat {@see Graph::toRdfPhp()} — bukan `all('?s', '?p', '?o')`,
 * yang mengembalikan kosong pada EasyRdf 1.19 — sehingga tipe objek
 * (`uri`/`literal`/`bnode`) bisa dibedakan tanpa menebak dari isi string.
 * Subjek blank node selalu dilewati: ontologi memuat blok `owl:Restriction`
 * sebagai blank node dan tidak boleh dilaporkan sebagai kelas asing.
 */
class OntologyChecker
{
    /** Namespace ontologi museum. */
    private const SDP = 'https://museumsumatera.id/ontology#';

    private const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

    private const RDF_PROPERTY = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#Property';

    private const RDFS_CLASS = 'http://www.w3.org/2000/01/rdf-schema#Class';

    private const RDFS_DOMAIN = 'http://www.w3.org/2000/01/rdf-schema#domain';

    private const RDFS_RANGE = 'http://www.w3.org/2000/01/rdf-schema#range';

    private const RDFS_SUBCLASS = 'http://www.w3.org/2000/01/rdf-schema#subClassOf';

    private const OWL_CLASS = 'http://www.w3.org/2002/07/owl#Class';

    private const OWL_OBJECT_PROPERTY = 'http://www.w3.org/2002/07/owl#ObjectProperty';

    private const OWL_DATATYPE_PROPERTY = 'http://www.w3.org/2002/07/owl#DatatypeProperty';

    private const OWL_INVERSE_OF = 'http://www.w3.org/2002/07/owl#inverseOf';

    private const OWL_DISJOINT_WITH = 'http://www.w3.org/2002/07/owl#disjointWith';

    /** Kelas akar yang subkelasnya wajib berisi individu. */
    private const MUSEUM = self::SDP.'Museum';

    /** Namespace resource graf data; dipotong untuk slug aturan 6. */
    private const RESOURCE = 'https://museumsumatera.id/resource/';

    private const LEVEL_ERROR = 'error';

    private const LEVEL_WARNING = 'warning';

    /**
     * Tipe yang menandai sebuah IRI sebagai properti (objek, data, atau variannya).
     *
     * @var array<int, string>
     */
    private const PROPERTY_TYPES = [
        self::OWL_OBJECT_PROPERTY,
        self::OWL_DATATYPE_PROPERTY,
        'http://www.w3.org/2002/07/owl#AnnotationProperty',
        'http://www.w3.org/2002/07/owl#FunctionalProperty',
        'http://www.w3.org/2002/07/owl#InverseFunctionalProperty',
        'http://www.w3.org/2002/07/owl#SymmetricProperty',
        'http://www.w3.org/2002/07/owl#TransitiveProperty',
        self::RDF_PROPERTY,
    ];

    /**
     * @return array<int, Finding>
     */
    public function check(Graph $ontology, Graph $data): array
    {
        $skema = $this->indexOntology($ontology);
        $isi = $this->indexData($data, $skema);

        $findings = [];

        $this->checkDomainRange($skema, $findings);
        $this->checkDoubleMeaning($skema, $isi, $findings);
        $this->checkUndeclared($skema, $isi, $findings);
        $this->checkDisjoint($skema, $isi, $findings);
        $this->checkEmptySubclass($skema, $isi, $findings);
        $this->checkDomainRangeViolation($skema, $isi, $findings);

        return $findings;
    }

    // ------------------------------------------------------------- Indeks graf

    /**
     * Ringkasan ontologi yang dibutuhkan keenam aturan.
     *
     * @return array{
     *     classes: array<string, true>,
     *     objectProperties: array<string, true>,
     *     datatypeProperties: array<string, true>,
     *     properties: array<string, true>,
     *     inverse: array<string, true>,
     *     domains: array<string, array<int, string>>,
     *     ranges: array<string, array<int, string>>,
     *     superClasses: array<string, array<int, string>>,
     *     disjoint: array<int, array{0: string, 1: string}>
     * }
     */
    private function indexOntology(Graph $ontology): array
    {
        $skema = [
            'classes' => [],
            'objectProperties' => [],
            'datatypeProperties' => [],
            'properties' => [],
            'inverse' => [],
            'domains' => [],
            'ranges' => [],
            'superClasses' => [],
            'disjoint' => [],
        ];

        foreach ($ontology->toRdfPhp() as $subjek => $predikat) {
            // Blok owl:Restriction hadir sebagai blank node; bukan kelas maupun properti.
            if ($this->blankNode($subjek)) {
                continue;
            }

            foreach ($predikat as $properti => $objek) {
                $daftar = $this->uris($objek);

                switch ($properti) {
                    case self::RDF_TYPE:
                        foreach ($daftar as $tipe) {
                            if ($tipe === self::OWL_CLASS || $tipe === self::RDFS_CLASS) {
                                $skema['classes'][$subjek] = true;
                            }

                            if ($tipe === self::OWL_OBJECT_PROPERTY) {
                                $skema['objectProperties'][$subjek] = true;
                            }

                            if ($tipe === self::OWL_DATATYPE_PROPERTY) {
                                $skema['datatypeProperties'][$subjek] = true;
                            }

                            if (in_array($tipe, self::PROPERTY_TYPES, true)) {
                                $skema['properties'][$subjek] = true;
                            }
                        }

                        break;

                    case self::RDFS_DOMAIN:
                        foreach ($daftar as $kelas) {
                            $skema['domains'][$subjek][] = $kelas;
                        }

                        break;

                    case self::RDFS_RANGE:
                        foreach ($daftar as $kelas) {
                            $skema['ranges'][$subjek][] = $kelas;
                        }

                        break;

                    case self::RDFS_SUBCLASS:
                        foreach ($daftar as $induk) {
                            $skema['superClasses'][$subjek][] = $induk;
                        }

                        break;

                    case self::OWL_INVERSE_OF:
                        if ($daftar !== []) {
                            $skema['inverse'][$subjek] = true;
                        }

                        break;

                    case self::OWL_DISJOINT_WITH:
                        foreach ($daftar as $lain) {
                            $skema['disjoint'][] = [$subjek, $lain];
                        }

                        break;
                }
            }
        }

        return $skema;
    }

    /**
     * Ringkasan graf data: tipe langsung, tipe efektif (termasuk superkelas),
     * kelas/properti yang dipakai, dan setiap tepi (subjek–properti–objek).
     *
     * @param  array<string, mixed>  $skema
     * @return array{
     *     types: array<string, array<int, string>>,
     *     effectiveTypes: array<string, array<string, true>>,
     *     predicates: array<string, true>,
     *     usedTypes: array<string, true>,
     *     literalOnObjectProperty: array<string, true>,
     *     edges: array<int, array{0: string, 1: string, 2: string, 3: string}>,
     *     blank: array<string, true>
     * }
     */
    private function indexData(Graph $data, array $skema): array
    {
        $isi = [
            'types' => [],
            'effectiveTypes' => [],
            'predicates' => [],
            'usedTypes' => [],
            'literalOnObjectProperty' => [],
            'edges' => [],
            'blank' => [],
        ];

        foreach ($data->toRdfPhp() as $subjek => $predikat) {
            $blank = $this->blankNode($subjek);

            if ($blank) {
                $isi['blank'][$subjek] = true;
            }

            foreach ($predikat as $properti => $objek) {
                // Properti yang dipakai blank node tetap dihitung sebagai dipakai,
                // tetapi blank node tidak pernah dilaporkan sebagai pelanggar.
                $isi['predicates'][$properti] = true;

                foreach ($objek as $satu) {
                    $tipeObjek = (string) ($satu['type'] ?? 'literal');
                    $nilai = (string) ($satu['value'] ?? '');

                    if ($properti === self::RDF_TYPE) {
                        if ($tipeObjek !== 'uri') {
                            continue;
                        }

                        // Tipe blank node dicatat supaya objek blank node masih bisa
                        // diperiksa range-nya; yang tidak boleh adalah blank node
                        // menjadi subjek temuan.
                        $isi['types'][$subjek][] = $nilai;

                        if (! $blank) {
                            $isi['usedTypes'][$nilai] = true;
                        }

                        continue;
                    }

                    if ($blank) {
                        continue;
                    }

                    if ($tipeObjek === 'literal' && isset($skema['objectProperties'][$properti])) {
                        $isi['literalOnObjectProperty'][$properti."\x00".$subjek] = true;
                    }

                    $isi['edges'][] = [$subjek, $properti, $tipeObjek, $nilai];
                }
            }
        }

        foreach ($isi['types'] as $subjek => $tipe) {
            $isi['effectiveTypes'][$subjek] = $this->effectiveTypes($tipe, $skema['superClasses']);
        }

        return $isi;
    }

    // ------------------------------------------------------------------ Aturan

    /**
     * Aturan 1: setiap `owl:ObjectProperty` wajib punya `rdfs:domain` dan
     * `rdfs:range`, kecuali properti ber-`owl:inverseOf` (pasangan invers
     * sengaja tidak menyimpan domain/range; lihat ontology/museum-sumatera.ttl).
     *
     * @param  array<string, mixed>  $skema
     * @param  array<int, Finding>  $findings
     */
    private function checkDomainRange(array $skema, array &$findings): void
    {
        foreach (array_keys($skema['objectProperties']) as $properti) {
            if (isset($skema['inverse'][$properti])) {
                continue;
            }

            $punyaDomain = ($skema['domains'][$properti] ?? []) !== [];
            $punyaRange = ($skema['ranges'][$properti] ?? []) !== [];

            if ($punyaDomain && $punyaRange) {
                continue;
            }

            $kurang = match (true) {
                ! $punyaDomain && ! $punyaRange => 'rdfs:domain maupun rdfs:range',
                ! $punyaDomain => 'rdfs:domain',
                default => 'rdfs:range',
            };

            $findings[] = new Finding(
                $this->localName($properti),
                'domain-range',
                self::LEVEL_ERROR,
                "Properti objek tidak punya {$kurang}; lengkapi domain/range atau nyatakan owl:inverseOf.",
            );
        }
    }

    /**
     * Aturan 2: tidak boleh ada properti bermakna ganda — dideklarasikan
     * sekaligus sebagai properti objek dan properti data, atau properti objek
     * yang dipakai dengan objek literal di graf data.
     *
     * @param  array<string, mixed>  $skema
     * @param  array<string, mixed>  $isi
     * @param  array<int, Finding>  $findings
     */
    private function checkDoubleMeaning(array $skema, array $isi, array &$findings): void
    {
        foreach (array_keys($skema['objectProperties']) as $properti) {
            if (! isset($skema['datatypeProperties'][$properti])) {
                continue;
            }

            $findings[] = new Finding(
                $this->localName($properti),
                'makna-ganda',
                self::LEVEL_ERROR,
                'Properti dideklarasikan sekaligus sebagai owl:ObjectProperty dan owl:DatatypeProperty; satu properti hanya boleh punya satu arti.',
            );
        }

        foreach (array_keys($isi['literalOnObjectProperty'] ?? []) as $kunci) {
            [$properti, $subjek] = explode("\x00", $kunci, 2);

            $findings[] = new Finding(
                $this->localName($properti),
                'makna-ganda',
                self::LEVEL_ERROR,
                'Properti objek dipakai dengan literal pada '.$this->localName($subjek).'; properti objek harus menunjuk IRI.',
            );
        }
    }

    /**
     * Aturan 3: kelas dan properti ber-namespace `sdp:` yang dipakai graf data
     * tetapi tidak dideklarasikan ontologi. Subjek blank node dilewati.
     *
     * @param  array<string, mixed>  $skema
     * @param  array<string, mixed>  $isi
     * @param  array<int, Finding>  $findings
     */
    private function checkUndeclared(array $skema, array $isi, array &$findings): void
    {
        foreach ($isi['usedTypes'] ?? [] as $kelas => $_) {
            if (! $this->namespaceSdp($kelas) || isset($skema['classes'][$kelas])) {
                continue;
            }

            $findings[] = new Finding(
                $this->localName($kelas),
                'kelas-tak-deklarasi',
                self::LEVEL_ERROR,
                'Kelas dipakai graf data tetapi tidak dideklarasikan sebagai owl:Class di ontologi.',
            );
        }

        foreach (array_keys($isi['predicates']) as $properti) {
            if ($properti === self::RDF_TYPE || ! $this->namespaceSdp($properti) || isset($skema['properties'][$properti])) {
                continue;
            }

            $findings[] = new Finding(
                $this->localName($properti),
                'properti-tak-deklarasi',
                self::LEVEL_ERROR,
                'Properti dipakai graf data tetapi tidak dideklarasikan di ontologi.',
            );
        }
    }

    /**
     * Aturan 4: individu tidak boleh menempati dua kelas `owl:disjointWith`.
     * Tipe subkelas ikut dihitung, dan pasangan diperiksa dua arah karena
     * `owl:disjointWith` boleh ditulis pada salah satu kelas saja.
     *
     * @param  array<string, mixed>  $skema
     * @param  array<string, mixed>  $isi
     * @param  array<int, Finding>  $findings
     */
    private function checkDisjoint(array $skema, array $isi, array &$findings): void
    {
        // `owl:disjointWith` boleh ditulis pada salah satu kelas saja, jadi pasangan
        // dikunci pada bentuk tak berurut agar tidak dilaporkan dua kali.
        $pasangan = [];

        foreach ($skema['disjoint'] as [$kiri, $kanan]) {
            $urut = [$kiri, $kanan];
            sort($urut);
            $pasangan[implode("\x00", $urut)] = $urut;
        }

        foreach ($isi['effectiveTypes'] as $subjek => $tipe) {
            // Blank node tidak punya nama yang bisa dilaporkan; sama seperti aturan 3 dan 6.
            if (isset($isi['blank'][$subjek])) {
                continue;
            }

            foreach ($pasangan as [$kiri, $kanan]) {
                if (! isset($tipe[$kiri], $tipe[$kanan])) {
                    continue;
                }

                $findings[] = new Finding(
                    $this->localName($subjek),
                    'disjoint',
                    self::LEVEL_ERROR,
                    'Individu menempati dua kelas yang saling owl:disjointWith: '
                        .$this->qname($kiri).' dan '.$this->qname($kanan).'.',
                );
            }
        }
    }

    /**
     * Aturan 5: setiap subkelas `sdp:Museum` harus punya individu di graf data.
     * Kelas lain boleh kosong; hanya cabang Museum yang diperiksa.
     *
     * @param  array<string, mixed>  $skema
     * @param  array<string, mixed>  $isi
     * @param  array<int, Finding>  $findings
     */
    private function checkEmptySubclass(array $skema, array $isi, array &$findings): void
    {
        $terisi = [];

        foreach ($isi['effectiveTypes'] as $tipe) {
            foreach (array_keys($tipe) as $kelas) {
                $terisi[$kelas] = true;
            }
        }

        foreach ($this->museumSubclasses($skema['superClasses']) as $kelas) {
            if (isset($terisi[$kelas])) {
                continue;
            }

            $findings[] = new Finding(
                $this->localName($kelas),
                'subkelas-kosong',
                self::LEVEL_WARNING,
                'Subkelas sdp:Museum tidak punya satu pun individu di graf data.',
            );
        }
    }

    /**
     * Aturan 6: subjek dan objek yang memakai properti ber-`rdfs:domain`/
     * `rdfs:range` kelas `sdp:` harus benar-benar bertipe kelas itu atau
     * subkelasnya. Range literal (`xsd:*`) dan objek literal tidak diperiksa.
     * Subjek blank node dilewati.
     *
     * @param  array<string, mixed>  $skema
     * @param  array<string, mixed>  $isi
     * @param  array<int, Finding>  $findings
     */
    private function checkDomainRangeViolation(array $skema, array $isi, array &$findings): void
    {
        // Satu individu bisa punya beberapa nilai untuk properti yang sama, sehingga
        // satu pelanggaran domain/range bisa tersusur berkali-kali dengan pesan
        // identik. Kunci (entitas, properti, kelas) menjaga laporan tetap unik.
        $tercatat = [];

        foreach ($isi['edges'] ?? [] as $sisi) {
            [$subjek, $properti, $tipeObjek, $objek] = $sisi;

            foreach ($skema['domains'][$properti] ?? [] as $kelas) {
                if (! $this->kelasSdp($skema, $isi, $kelas)) {
                    continue;
                }

                if (isset($isi['effectiveTypes'][$subjek][$kelas])) {
                    continue;
                }

                $kunci = 'domain'."\x00".$subjek."\x00".$properti."\x00".$kelas;

                if (isset($tercatat[$kunci])) {
                    continue;
                }

                $tercatat[$kunci] = true;

                $findings[] = new Finding(
                    $this->resourcePath($subjek),
                    'domain-range-dilanggar',
                    self::LEVEL_ERROR,
                    'Subjek '.$this->qname($subjek).' memakai properti '.$this->qname($properti)
                        .' yang ber-rdfs:domain '.$this->qname($kelas)
                        .', tetapi tidak bertipe kelas itu maupun subkelasnya.',
                );
            }

            // Literal tidak pernah diperiksa terhadap range kelas, dan blank node
            // tidak punya IRI yang bisa dicocokkan dengan kelas bernama.
            if ($tipeObjek !== 'uri') {
                continue;
            }

            foreach ($skema['ranges'][$properti] ?? [] as $kelas) {
                if (! $this->kelasSdp($skema, $isi, $kelas)) {
                    continue;
                }

                if (isset($isi['effectiveTypes'][$objek][$kelas])) {
                    continue;
                }

                $kunci = 'range'."\x00".$objek."\x00".$properti."\x00".$kelas;

                if (isset($tercatat[$kunci])) {
                    continue;
                }

                $tercatat[$kunci] = true;

                $findings[] = new Finding(
                    $this->resourcePath($objek),
                    'domain-range-dilanggar',
                    self::LEVEL_ERROR,
                    'Objek '.$this->qname($objek).' dari properti '.$this->qname($properti)
                        .' tidak bertipe '.$this->qname($kelas)
                        .' maupun subkelasnya seperti yang diminta rdfs:range.',
                );
            }
        }
    }

    // ------------------------------------------------------------------ Helper

    /**
     * Nama lokal sebuah IRI: bagian setelah `#` atau `/` terakhir.
     */
    private function localName(string $iri): string
    {
        if ($this->blankNode($iri)) {
            return substr($iri, 2);
        }

        $pagar = strrpos($iri, '#');
        $garis = strrpos($iri, '/');
        $potong = max($pagar === false ? -1 : $pagar, $garis === false ? -1 : $garis);

        return $potong === -1 ? $iri : substr($iri, $potong + 1);
    }

    private function blankNode(string $iri): bool
    {
        return str_starts_with($iri, '_:');
    }

    /**
     * Jalur resource untuk slug aturan 6: IRI tanpa prefiks
     * `https://museumsumatera.id/resource/`, sehingga
     * `.../resource/museum/aceh/image/1` menjadi `museum/aceh/image/1`.
     * Kelas/properti `sdp:` memakai jalur setelah `#`. IRI lain (dan blank node)
     * jatuh kembali ke nama lokal agar slug tetap pendek.
     */
    private function resourcePath(string $iri): string
    {
        foreach ([self::RESOURCE, self::SDP] as $namespace) {
            if (str_starts_with($iri, $namespace)) {
                return substr($iri, strlen($namespace));
            }
        }

        return $this->localName($iri);
    }

    /**
     * Bentuk pendek untuk pesan: `sdp:`/`res:`/`xsd:`/`owl:`/`rdfs:` bila
     * dikenali, selain itu IRI lengkap. IRI lengkap dipakai agar pesan tetap
     * bisa ditelusuri ketika namespace-nya tidak dikenal.
     */
    private function qname(string $iri): string
    {
        $dikenal = [
            self::SDP => 'sdp:',
            'https://museumsumatera.id/resource/' => 'res:',
            'http://www.w3.org/2001/XMLSchema#' => 'xsd:',
            'http://www.w3.org/2002/07/owl#' => 'owl:',
            'http://www.w3.org/2000/01/rdf-schema#' => 'rdfs:',
            'http://www.w3.org/1999/02/22-rdf-syntax-ns#' => 'rdf:',
        ];

        foreach ($dikenal as $namespace => $prefix) {
            if (str_starts_with($iri, $namespace)) {
                return $prefix.substr($iri, strlen($namespace));
            }
        }

        return $iri;
    }

    private function namespaceSdp(string $iri): bool
    {
        return str_starts_with($iri, self::SDP);
    }

    /**
     * Kelas yang boleh diperiksa pada aturan 6: harus ber-namespace `sdp:` dan
     * benar-benar ada — dideklarasikan sebagai kelas ontologi atau setidaknya
     * dipakai sebagai tipe di graf data. Range seperti `xsd:string`/`xsd:anyURI`
     * tidak pernah diperiksa, dan kelas hantu tidak membanjiri laporan.
     *
     * @param  array<string, mixed>  $skema
     * @param  array<string, mixed>  $isi
     */
    private function kelasSdp(array $skema, array $isi, string $iri): bool
    {
        if (! $this->namespaceSdp($iri)) {
            return false;
        }

        return isset($skema['classes'][$iri]) || isset($isi['usedTypes'][$iri]);
    }

    /**
     * Seluruh turunan `sdp:Museum` (transitif), tanpa Museum itu sendiri.
     *
     * @param  array<string, array<int, string>>  $superClasses
     * @return array<int, string>
     */
    private function museumSubclasses(array $superClasses): array
    {
        $hasil = [];
        $antrean = [self::MUSEUM];

        while ($antrean !== []) {
            $induk = array_shift($antrean);

            foreach ($superClasses as $kelas => $daftarInduk) {
                if (! in_array($induk, $daftarInduk, true) || isset($hasil[$kelas])) {
                    continue;
                }

                $hasil[$kelas] = true;
                $antrean[] = $kelas;
            }
        }

        return array_keys($hasil);
    }

    /**
     * Tipe efektif sebuah individu: tipe langsung ditambah seluruh superkelasnya.
     *
     * @param  array<int, string>  $types
     * @param  array<string, array<int, string>>  $superClasses
     * @return array<string, true>
     */
    private function effectiveTypes(array $types, array $superClasses): array
    {
        $efektif = [];
        $antrean = $types;

        while ($antrean !== []) {
            $kelas = array_shift($antrean);

            if (isset($efektif[$kelas])) {
                continue;
            }

            $efektif[$kelas] = true;

            foreach ($superClasses[$kelas] ?? [] as $induk) {
                $antrean[] = $induk;
            }
        }

        return $efektif;
    }

    /**
     * Nilai objek bertipe `uri` saja; literal dan blank node dibuang.
     *
     * @param  array<int, array<string, mixed>>  $objek
     * @return array<int, string>
     */
    private function uris(array $objek): array
    {
        $hasil = [];

        foreach ($objek as $satu) {
            if (($satu['type'] ?? null) === 'uri') {
                $hasil[] = (string) $satu['value'];
            }
        }

        return $hasil;
    }
}
