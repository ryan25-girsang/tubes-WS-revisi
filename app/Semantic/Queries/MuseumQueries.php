<?php

namespace App\Semantic\Queries;

use App\Services\FusekiClient;

/**
 * Query untuk halaman museum.
 *
 * Pameran, galeri, poin pengamatan, dan sumber diambil dengan query terpisah,
 * bukan satu query besar, karena menggabungkannya menghasilkan perkalian baris:
 * museum dengan 5 pameran dan 3 foto akan mengembalikan 15 baris.
 */
class MuseumQueries
{
    private const PREFIX = <<<'SPARQL'
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX res:  <https://museumsumatera.id/resource/>
PREFIX xsd:  <http://www.w3.org/2001/XMLSchema#>
SPARQL;

    /**
     * Basis IRI resource, tanpa prefiks `res:` untuk subjek museum.
     *
     * Jangan diganti menjadi `res:museum/{slug}`. Fuseki 6.3.0 salah menjawab
     * prefixed name yang memuat garis miring di nama lokalnya (`res:museum/foo`):
     * kueri mengembalikan **nol baris** tanpa galat, sedangkan IRI penuh
     * `<https://museumsumatera.id/resource/museum/foo>` mengembalikan hasil benar.
     * Karena itu subjek museum selalu ditulis sebagai IRI penuh lewat {@see iri()},
     * dan prefiks `res:` hanya dipakai untuk objek yang nama lokalnya tanpa `/`
     * (`res:theme/etnografi` juga kena, jadi objek pun ditulis penuh).
     */
    private const RES = 'https://museumsumatera.id/resource/';

    /** Bobot alasan relasi, dari yang paling kuat. Dipakai `related()`. */
    public const BOBOT = [
        'relasi eksplisit' => 4,
        'tema sama' => 3,
        'kota sama' => 2,
        'era sama' => 1,
        'bab bersebelahan' => 1,
    ];

    public function __construct(private FusekiClient $fuseki) {}

    /**
     * Satu museum beserta seluruh atributnya.
     *
     * `?tema` bisa keluar lebih dari satu baris per museum (21 museum punya 2 tema).
     * `SELECT DISTINCT` tidak menolong karena barisnya memang beda di kolom tema,
     * jadi atribut tunggal diambil dari baris pertama dan tema dikumpulkan jadi daftar.
     *
     * @return array<string, mixed>|null null bila museum tidak ada
     */
    public function museum(string $slug): ?array
    {
        $baris = $this->fuseki->query($this->museumQuery($slug));

        if ($baris === []) {
            return null;
        }

        $pertama = $baris[0];

        $tema = [];
        foreach ($baris as $r) {
            if (isset($r['tema']) && $r['tema'] !== null && ! in_array($r['tema'], $tema, true)) {
                $tema[] = $r['tema'];
            }
        }

        // Kategori koleksi dan fasilitas juga berulang per baris, sama seperti tema.
        $kategori = [];
        $fasilitas = [];
        foreach ($baris as $r) {
            foreach (['kategori' => &$kategori, 'fasilitas' => &$fasilitas] as $kolom => &$daftar) {
                $nilai = $r[$kolom] ?? null;

                if ($nilai !== null && $nilai !== '' && ! in_array($nilai, $daftar, true)) {
                    $daftar[] = $nilai;
                }
            }
            unset($daftar);
        }

        return [
            'slug' => $slug,
            'iri' => $pertama['museum'] ?? '',
            'nama' => $pertama['nama'] ?? '',
            'kota' => $pertama['kota'] ?? null,
            'provinsi' => $pertama['provinsi'] ?? null,
            'tema' => $tema,
            'era' => $pertama['era'] ?? null,
            'tahun' => isset($pertama['tahun']) ? (int) $pertama['tahun'] : null,
            'deskripsi' => $pertama['deskripsi'] ?? null,
            'alamat' => $pertama['alamat'] ?? null,
            'lat' => $pertama['lat'] ?? null,
            'lon' => $pertama['lon'] ?? null,
            'verifikasi' => $pertama['verifikasi'] ?? null,
            'bab' => isset($pertama['bab']) ? (int) $pertama['bab'] : null,
            'judulBab' => $pertama['judulBab'] ?? null,
            'sejarah' => $pertama['sejarah'] ?? null,
            'ukuranKoleksi' => isset($pertama['ukuranKoleksi']) ? (int) $pertama['ukuranKoleksi'] : null,
            'kategori' => $kategori,
            'fasilitas' => $fasilitas,
        ];
    }

    public function museumQuery(string $slug): string
    {
        $iri = $this->iri($slug);

        return self::PREFIX.'

SELECT ?museum ?nama ?kota ?provinsi ?tema ?era ?tahun ?deskripsi
       ?alamat ?lat ?lon ?verifikasi ?bab ?judulBab ?sejarah
       ?ukuranKoleksi ?kategori ?fasilitas
WHERE {
  BIND('.$iri.' AS ?museum)
  ?museum rdfs:label ?nama .
  OPTIONAL { ?museum sdp:locatedInCity ?kotaNode . ?kotaNode rdfs:label ?kota . }
  OPTIONAL { ?museum sdp:locatedInProvince ?provNode . ?provNode rdfs:label ?provinsi . }
  OPTIONAL { ?museum sdp:hasTheme ?temaNode . ?temaNode rdfs:label ?tema . }
  OPTIONAL { ?museum sdp:hasEra ?eraNode . ?eraNode rdfs:label ?era . }
  OPTIONAL { ?museum sdp:establishedYear ?tahunLiteral .
             BIND(xsd:integer(STR(?tahunLiteral)) AS ?tahun) }
  OPTIONAL { ?museum sdp:description ?deskripsi . }
  OPTIONAL { ?museum sdp:address ?alamat . }
  OPTIONAL { ?museum sdp:latitude ?lat . }
  OPTIONAL { ?museum sdp:longitude ?lon . }
  OPTIONAL { ?museum sdp:verificationStatus ?verifikasi . }
  OPTIONAL { ?museum sdp:history ?sejarah . }
  OPTIONAL { ?museum sdp:collectionSize ?ukuranKoleksi . }
  OPTIONAL { ?museum sdp:hasCollection ?koleksiNode .
             ?koleksiNode sdp:collectionCategory ?kategori . }
  OPTIONAL { ?museum sdp:hasFacility ?fasilitasNode .
             ?fasilitasNode sdp:facilityName ?fasilitas . }
  OPTIONAL { ?museum sdp:chapter ?babNode .
             ?babNode sdp:chapterIndex ?bab ;
                     sdp:chapterTitle ?judulBab . }
}';
    }

    /**
     * Isi pameran, dengan benda andalan tampil lebih dulu.
     *
     * @return array<int, array<string, string|bool|null>>
     */
    public function exhibits(string $slug): array
    {
        $baris = $this->fuseki->query($this->exhibitsQuery($slug));

        foreach ($baris as &$satu) {
            $satu['andalan'] = $this->boolean($satu['andalan'] ?? null);
        }
        unset($satu);

        // Benda andalan lebih dulu; nama sebagai pemecah seri supaya urutannya
        // sama setiap kali halaman dimuat.
        usort($baris, function (array $a, array $b): int {
            return ((int) $b['andalan'] <=> (int) $a['andalan'])
                ?: strcmp((string) $a['judul'], (string) $b['judul']);
        });

        return $baris;
    }

    /** `xsd:boolean` dari Fuseki datang sebagai "true"/"false"/"1"/"0". */
    private function boolean(mixed $nilai): bool
    {
        return in_array(mb_strtolower((string) $nilai, 'UTF-8'), ['true', '1'], true);
    }

    public function exhibitsQuery(string $slug): string
    {
        return self::PREFIX.'

SELECT ?judul ?deskripsi ?periode ?asal ?bahan ?andalan
WHERE {
  '.$this->iri($slug).' sdp:hasExhibit ?node .
  ?node sdp:exhibitTitle ?judul .
  OPTIONAL { ?node sdp:exhibitDescription ?deskripsi . }
  OPTIONAL { ?node sdp:exhibitPeriod ?periode . }
  OPTIONAL { ?node sdp:exhibitOrigin ?asal . }
  OPTIONAL { ?node sdp:exhibitMaterial ?bahan . }
  OPTIONAL { ?node sdp:exhibitHighlight ?andalan . }
}
ORDER BY ?judul';
    }

    /**
     * Foto galeri, dengan butir poin pengamatan ditempelkan per foto.
     *
     * Poin pengamatan diambil lewat query terpisah lalu dikelompokkan per
     * `?indexFoto`. Kalau digabung ke query galeri, satu foto dengan 4 butir
     * akan muncul 4 kali di daftar galeri.
     *
     * @return array<int, array<string, mixed>>
     */
    public function gallery(string $slug): array
    {
        $foto = $this->fuseki->query($this->galleryQuery($slug));
        $butir = $this->fuseki->query($this->imageDetailQuery($slug));

        $perFoto = [];
        foreach ($butir as $b) {
            $index = (int) ($b['indexFoto'] ?? 0);
            $teks = $b['teks'] ?? '';
            if ($index < 1 || $teks === null || $teks === '') {
                continue;
            }
            $perFoto[$index][] = $teks;
        }

        $hasil = [];
        foreach ($foto as $f) {
            $index = (int) ($f['index'] ?? 0);

            $hasil[] = [
                'index' => $index,
                'url' => $f['url'] ?? '',
                'alt' => $f['alt'] ?? null,
                'judul' => $f['judul'] ?? null,
                'latar' => $f['latar'] ?? null,
                'periode' => $f['periode'] ?? null,
                'kredit' => $f['kredit'] ?? null,
                'lisensi' => $f['lisensi'] ?? null,
                'lisensiUrl' => $f['lisensiUrl'] ?? null,
                'keterangan' => $f['keterangan'] ?? null,
                'sumberFoto' => $f['sumberFoto'] ?? null,
                'detail' => $perFoto[$index] ?? [],
            ];
        }

        return $hasil;
    }

    public function galleryQuery(string $slug): string
    {
        return self::PREFIX.'

SELECT ?index ?url ?alt ?judul ?latar ?periode ?kredit ?lisensi ?lisensiUrl ?keterangan ?sumberFoto
WHERE {
  '.$this->iri($slug).' sdp:hasImage ?node .
  ?node sdp:imageIndex ?index ;
        sdp:imageUrl ?url .
  OPTIONAL { ?node sdp:imageAlt ?alt . }
  OPTIONAL { ?node sdp:imageTitle ?judul . }
  OPTIONAL { ?node sdp:imageBackground ?latar . }
  OPTIONAL { ?node sdp:imagePeriod ?periode . }
  OPTIONAL { ?node sdp:imageCredit ?kredit . }
  OPTIONAL { ?node sdp:imageLicense ?lisensi . }
  OPTIONAL { ?node sdp:imageLicenseUrl ?lisensiUrl . }
  OPTIONAL { ?node sdp:imageCaption ?keterangan . }
  OPTIONAL { ?node sdp:imageSource ?sumberFoto . }
}
ORDER BY ?index';
    }

    public function imageDetailQuery(string $slug): string
    {
        return self::PREFIX.'

SELECT ?indexFoto ?urutan ?teks
WHERE {
  '.$this->iri($slug).' sdp:hasImage ?node .
  ?node sdp:imageIndex ?indexFoto ;
        sdp:imageDetail ?butir .
  ?butir sdp:detailIndex ?urutan ;
         sdp:detailText ?teks .
}
ORDER BY ?indexFoto ?urutan';
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    public function sources(string $slug): array
    {
        return $this->fuseki->query($this->sourcesQuery($slug));
    }

    public function sourcesQuery(string $slug): string
    {
        return self::PREFIX.'

SELECT ?label ?url
WHERE {
  '.$this->iri($slug).' sdp:hasSource ?node .
  ?node sdp:sourceLabel ?label ;
        sdp:sourceUrl ?url .
}
ORDER BY ?label';
    }

    /**
     * Benang merah antar museum, dihitung dari graf lewat CONSTRUCT (materi P11).
     *
     * CONSTRUCT menghasilkan graf relasi, bukan tabel: tiap kandidat mendapat
     * triple `sdp:terhubungDengan` dan satu atau lebih triple `sdp:alasan`.
     * Alasan ditulis spesifik (mis. "tema sama: etnografi") supaya dua tema
     * bersama menghasilkan dua triple berbeda — RDF membuang triple identik,
     * jadi tanpa ini dua tema bersama hanya terhitung satu.
     *
     * Hasil Turtle-nya diurai di sini, lalu skornya dijumlahkan memakai BOBOT.
     * Maksimal enam kandidat berskor tertinggi yang ditampilkan.
     *
     * @return array<int, array{slug: string, nama: string, skor: int, alasan: array<int, string>}>
     */
    public function related(string $slug, int $limit = 6): array
    {
        $turtle = $this->fuseki->construct($this->relatedQuery($slug));

        $kandidat = $this->uraiTurtle($turtle);

        $hasil = [];
        foreach ($kandidat as $iri => $data) {
            $skor = 0;
            $alasan = [];

            foreach ($data['alasan'] as $a) {
                foreach (self::BOBOT as $jenis => $bobot) {
                    if (str_starts_with($a, $jenis)) {
                        $skor += $bobot;
                        break;
                    }
                }
                $alasan[] = $a;
            }

            if ($skor <= 0 || $data['nama'] === '') {
                continue;
            }

            $hasil[] = [
                'slug' => $this->slugDariIri($iri),
                'nama' => $data['nama'],
                'skor' => $skor,
                'alasan' => array_values(array_unique($alasan)),
            ];
        }

        // Skor tertinggi lebih dulu; nama sebagai pemecah seri supaya urutannya
        // sama setiap kali halaman dimuat.
        usort($hasil, function (array $a, array $b): int {
            return $b['skor'] <=> $a['skor'] ?: strcmp($a['nama'], $b['nama']);
        });

        return array_slice($hasil, 0, $limit);
    }

    public function relatedQuery(string $slug): string
    {
        $iri = $this->iri($slug);

        return self::PREFIX.'

CONSTRUCT {
  ?lain sdp:terhubungDengan '.$iri.' .
  ?lain sdp:alasan ?alasan .
  ?lain rdfs:label ?nama .
}
WHERE {
  {
    '.$iri.' sdp:relatedMuseum ?lain .
    ?lain rdfs:label ?nama .
    BIND("relasi eksplisit" AS ?alasan)
  }
  UNION
  {
    '.$iri.' sdp:hasTheme ?tema .
    ?lain sdp:hasTheme ?tema .
    ?lain rdfs:label ?nama .
    ?tema rdfs:label ?temaLabel .
    FILTER(?lain != '.$iri.')
    BIND(CONCAT("tema sama: ", STR(?temaLabel)) AS ?alasan)
  }
  UNION
  {
    '.$iri.' sdp:locatedInCity ?kota .
    ?lain sdp:locatedInCity ?kota .
    ?lain rdfs:label ?nama .
    FILTER(?lain != '.$iri.')
    BIND("kota sama" AS ?alasan)
  }
  UNION
  {
    '.$iri.' sdp:hasEra ?era .
    ?lain sdp:hasEra ?era .
    ?lain rdfs:label ?nama .
    FILTER(?lain != '.$iri.')
    BIND("era sama" AS ?alasan)
  }
  UNION
  {
    '.$iri.' sdp:chapter ?babDiri .
    ?lain sdp:chapter ?babLain .
    ?lain rdfs:label ?nama .
    ?babDiri sdp:chapterIndex ?i1 .
    ?babLain sdp:chapterIndex ?i2 .
    FILTER(?lain != '.$iri.')
    FILTER(ABS(?i1 - ?i2) = 1)
    BIND("bab bersebelahan" AS ?alasan)
  }
}
LIMIT 200';
    }

    /**
     * Urai Turtle hasil CONSTRUCT menjadi peta IRI => nama + daftar alasan.
     *
     * Format balasan Fuseki menaruh subjek di awal blok lalu predikat berindentasi,
     * dan tiap blok dipisahkan baris kosong. Parser ini hanya membaca dua predikat
     * yang kita tulis sendiri (`sdp:alasan` dan `rdfs:label`), jadi tidak perlu
     * menjadi parser Turtle lengkap.
     *
     * @return array<string, array{nama: string, alasan: array<int, string>}>
     */
    private function uraiTurtle(string $turtle): array
    {
        $hasil = [];

        // Buang baris PREFIX dan komentar.
        $baris = [];
        foreach (preg_split('/\R/', $turtle) ?: [] as $b) {
            $rapi = trim($b);
            if ($rapi === '' || str_starts_with($rapi, 'PREFIX') || str_starts_with($rapi, '@prefix')
                || str_starts_with($rapi, '#')) {
                continue;
            }
            $baris[] = $b;
        }

        $subjek = null;

        foreach ($baris as $b) {
            $rapi = trim($b);

            // Subjek: baris tanpa indentasi yang diakhiri titik atau berisi predikat.
            $awalBlok = $b !== ltrim($b) ? false : true;

            if ($awalBlok && ! str_starts_with($rapi, ';')) {
                // Bisa jadi subjek baru, atau lanjutan predikat tanpa indentasi.
                if (preg_match('/^(\S+)\s+(sdp:|rdfs:|<)/', $rapi, $m)) {
                    $subjek = $m[1];
                } elseif (preg_match('/^(\S+)\s*$/', $rapi, $m)) {
                    $subjek = rtrim($m[1], '.');
                }
            }

            if ($subjek === null) {
                continue;
            }

            $hasil[$subjek] ??= ['nama' => '', 'alasan' => []];

            // Satu baris Turtle bisa memuat beberapa literal alasan sekaligus
            // (mis. "era sama" , "kota sama" , "relasi eksplisit"), jadi semua
            // literal di baris itu harus diambil, bukan hanya yang pertama.
            if (preg_match_all('/sdp:alasan\s+((?:"(?:[^"\\\\]|\\\\.)*"(?:\s*,\s*)?)+)/', $rapi, $blok)) {
                preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $blok[1][0], $literal);
                foreach ($literal[1] as $mentah) {
                    $nilai = stripcslashes($mentah);
                    if (! in_array($nilai, $hasil[$subjek]['alasan'], true)) {
                        $hasil[$subjek]['alasan'][] = $nilai;
                    }
                }
            }

            if (preg_match('/rdfs:label\s+"((?:[^"\\\\]|\\\\.)*)"/', $rapi, $m)) {
                $nilai = stripcslashes($m[1]);
                if ($hasil[$subjek]['nama'] === '') {
                    $hasil[$subjek]['nama'] = $nilai;
                }
            }
        }

        return $hasil;
    }

    /**
     * IRI lengkap sebuah museum dari slug-nya.
     *
     * Sengaja IRI penuh, bukan `res:{slug}`: lihat catatan di {@see self::RES}.
     */
    private function iri(string $slug): string
    {
        return '<'.self::RES.'museum/'.preg_replace('/[^a-z0-9-]/', '', strtolower($slug)).'>';
    }

    /** Nama resource terakhir dari sebuah IRI. */
    private function slugDariIri(string $iri): string
    {
        $iri = rtrim($iri, '.');
        $pos = strrpos($iri, '/');

        return $pos === false ? $iri : substr($iri, $pos + 1);
    }
}
