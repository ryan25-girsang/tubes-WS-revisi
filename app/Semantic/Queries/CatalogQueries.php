<?php

namespace App\Semantic\Queries;

use App\Services\FusekiClient;

/**
 * Query untuk halaman katalog.
 *
 * Satu query mengambil semua museum beserta atribut kartunya, lalu hasilnya
 * dikelompokkan per museum di PHP. Pengelompokan itu wajib: satu museum bisa
 * punya dua tema, sehingga `?tema` keluar sebagai dua baris. `SELECT DISTINCT`
 * tidak menolong karena barisnya memang berbeda di kolom tema — tanpa
 * pengelompokan, museum bertema ganda muncul dua kali sebagai kartu.
 *
 * Catatan penting soal `?deskripsi`, `?alamat`, dan `?sejarah`: variabel itu
 * **wajib** ada di `WHERE` karena `PencarianGraf` mencocokkan kata kunci ke
 * kolom-kolom itu. Bila variabelnya tidak terikat, `FILTER` tidak error tetapi
 * hasilnya hilang diam-diam — mencari "naskah" menghasilkan nol museum padahal
 * ada empat yang cocok. Ketiganya hanya dipakai untuk pencarian dan tidak pernah
 * ditampilkan di kartu.
 */
class CatalogQueries
{
    private const PREFIX = <<<'SPARQL'
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
PREFIX xsd:  <http://www.w3.org/2001/XMLSchema#>
PREFIX skos: <http://www.w3.org/2004/02/skos/core#>
SPARQL;

    /** Batas jumlah museum yang ditampilkan, supaya satu halaman tetap wajar. */
    public const BATAS = 60;

    public function __construct(private FusekiClient $fuseki) {}

    /**
     * Daftar museum untuk kartu katalog, sudah dikelompokkan per museum.
     *
     * @param  array{q?: string|null, province?: string|null, theme?: string|null, era?: string|null, minYear?: int|string|null, chapter?: int|string|null}  $filter
     * @return array<int, array{slug: string, nama: string, kota: string, provinsi: string, tema: array<int, string>, era: string, tahun: int|null, foto: string, verifikasi: string}>
     */
    public function catalog(array $filter = []): array
    {
        $baris = $this->fuseki->query($this->catalogQuery($filter));

        $museum = [];
        foreach ($baris as $r) {
            $iri = $r['museum'] ?? '';
            if ($iri === '') {
                continue;
            }

            $slug = substr($iri, strrpos($iri, '/') + 1);

            if (! isset($museum[$slug])) {
                $museum[$slug] = [
                    'slug' => $slug,
                    'nama' => $r['nama'] ?? '',
                    'kota' => $r['kota'] ?? '',
                    'provinsi' => $r['provinsi'] ?? '',
                    'tema' => [],
                    'era' => $r['era'] ?? '',
                    'tahun' => isset($r['tahun']) ? (int) $r['tahun'] : null,
                    'foto' => $r['foto'] ?? '',
                    'verifikasi' => $r['verifikasi'] ?? '',
                ];
            }

            $tema = $r['tema'] ?? '';
            if ($tema !== '' && $tema !== null && ! in_array($tema, $museum[$slug]['tema'], true)) {
                $museum[$slug]['tema'][] = $tema;
            }

            // Atribut tunggal diambil dari baris pertama yang benar-benar terisi,
            // karena baris pertama bisa saja kosong di kolom tertentu.
            foreach (['kota', 'provinsi', 'era', 'foto', 'verifikasi'] as $kolom) {
                if ($museum[$slug][$kolom] === '' && ($r[$kolom] ?? '') !== '' && $r[$kolom] !== null) {
                    $museum[$slug][$kolom] = $r[$kolom];
                }
            }
            if ($museum[$slug]['tahun'] === null && isset($r['tahun'])) {
                $museum[$slug]['tahun'] = (int) $r['tahun'];
            }
        }

        $museum = array_values($museum);

        // Urutan tetap sama setiap kali halaman dimuat.
        usort($museum, fn (array $a, array $b): int => strcmp($a['nama'], $b['nama']));

        return $museum;
    }

    /**
     * @param  array{q?: string|null, province?: string|null, theme?: string|null, era?: string|null, minYear?: int|string|null, chapter?: int|string|null}  $filter
     */
    public function catalogQuery(array $filter = []): string
    {
        $q = $filter['q'] ?? null;

        $kondisi = '';

        // Pencarian kata kunci. PencarianGraf mengembalikan potongan FILTER siap
        // tempel, atau string kosong bila kata kuncinya kosong. Ia mencakup kolom
        // museum sekaligus isi benda pameran, koleksi, fasilitas, foto, bab, dan
        // alias provinsi.
        if (is_string($q) && $q !== '') {
            $kondisi .= PencarianGraf::filter($q);
        }

        $provinsi = $this->teks($filter['province'] ?? null);
        if ($provinsi !== '') {
            $kondisi .= "\n  FILTER(LCASE(STR(?provinsi)) = ".$this->literal($provinsi).')';
        }

        $tema = $this->teks($filter['theme'] ?? null);
        if ($tema !== '') {
            $kondisi .= "\n  FILTER(LCASE(STR(?tema)) = ".$this->literal($tema).')';
        }

        $era = $this->teks($filter['era'] ?? null);
        if ($era !== '') {
            $kondisi .= "\n  FILTER(LCASE(STR(?era)) = ".$this->literal($era).')';
        }

        $minYear = $filter['minYear'] ?? null;
        if (is_int($minYear) || (is_string($minYear) && ctype_digit(trim($minYear)))) {
            $kondisi .= "\n  FILTER(?tahun >= ".max(0, (int) $minYear).')';
        }

        $chapter = $filter['chapter'] ?? null;
        if (is_int($chapter) || (is_string($chapter) && ctype_digit(trim($chapter)))) {
            $kondisi .= "\n  FILTER(?bab = ".max(1, (int) $chapter).')';
        }

        return self::PREFIX.'

SELECT DISTINCT ?museum ?nama ?kota ?provinsi ?tema ?era ?tahun ?foto ?verifikasi
WHERE {
  ?museum a sdp:Museum ;
          rdfs:label ?nama .

  OPTIONAL { ?museum sdp:locatedInCity ?kotaNode . ?kotaNode rdfs:label ?kota . }
  OPTIONAL { ?museum sdp:locatedInProvince ?provNode . ?provNode rdfs:label ?provinsi . }
  OPTIONAL { ?museum sdp:hasTheme ?temaNode . ?temaNode rdfs:label ?tema . }
  OPTIONAL { ?museum sdp:hasEra ?eraNode . ?eraNode rdfs:label ?era . }
  OPTIONAL { ?museum sdp:establishedYear ?tahunLiteral .
             BIND(xsd:integer(STR(?tahunLiteral)) AS ?tahun) }
  OPTIONAL { ?museum sdp:verificationStatus ?verifikasi . }

  # WAJIB: dipakai PencarianGraf untuk mencocokkan kata kunci. Jangan dihapus,
  # dan jangan ditampilkan di kartu.
  OPTIONAL { ?museum sdp:description ?deskripsi . }
  OPTIONAL { ?museum sdp:address ?alamat . }
  OPTIONAL { ?museum sdp:history ?sejarah . }

  OPTIONAL {
    ?museum sdp:hasImage ?img .
    ?img sdp:imageIndex 1 ;
         sdp:imageUrl ?foto .
  }

  OPTIONAL { ?museum sdp:chapter ?babNode .
             ?babNode sdp:chapterIndex ?bab . }
  '.$kondisi.'
}
ORDER BY ?nama ?tema
LIMIT '.self::BATAS;
    }

    /**
     * Pilihan filter untuk kotak di halaman katalog.
     *
     * Diambil dari graf, bukan daftar tetap di kode, supaya filter tidak pernah
     * menawarkan nilai yang tidak ada di data.
     *
     * @return array{provinsi: array<int, string>, tema: array<int, string>, era: array<int, string>}
     */
    public function pilihanFilter(): array
    {
        $rows = $this->fuseki->query($this->pilihanFilterQuery());

        $hasil = ['provinsi' => [], 'tema' => [], 'era' => []];
        foreach ($rows as $r) {
            $jenis = $r['jenis'] ?? '';
            $nilai = $r['nilai'] ?? '';

            if ($nilai === '' || $nilai === null || ! isset($hasil[$jenis])) {
                continue;
            }

            $hasil[$jenis][] = $nilai;
        }

        foreach ($hasil as $jenis => $daftar) {
            $daftar = array_values(array_unique($daftar));
            sort($daftar);
            $hasil[$jenis] = $daftar;
        }

        return $hasil;
    }

    public function pilihanFilterQuery(): string
    {
        return self::PREFIX.'

SELECT ?jenis ?nilai WHERE {
  { ?museum a sdp:Museum ; sdp:locatedInProvince ?n . ?n rdfs:label ?nilai . BIND("provinsi" AS ?jenis) }
  UNION
  { ?museum a sdp:Museum ; sdp:hasTheme ?n . ?n rdfs:label ?nilai . BIND("tema" AS ?jenis) }
  UNION
  { ?museum a sdp:Museum ; sdp:hasEra ?n . ?n rdfs:label ?nilai . BIND("era" AS ?jenis) }
}
ORDER BY ?jenis ?nilai';
    }

    /**
     * Kata kunci yang bisa dicoba pembaca, diambil dari graf.
     *
     * Dipakai sebagai chip saran saat kotak cari masih kosong, dan sebagai
     * "mungkin maksud Anda" saat hasil pencarian nol. Nilainya berasal dari kota,
     * provinsi, tema, dan era yang benar-benar punya museum, jadi tidak mungkin
     * menyarankan kata yang tidak menghasilkan apa pun.
     *
     * @return array<int, string>
     */
    public function saran(int $batas = 12): array
    {
        $batas = max(1, min(50, $batas));

        $baris = $this->fuseki->query($this->saranQuery());

        $saran = [];
        foreach ($baris as $r) {
            $nilai = $r['nilai'] ?? '';

            if ($nilai === '' || $nilai === null) {
                continue;
            }

            $saran[] = $nilai;
        }

        $saran = array_values(array_unique($saran));
        sort($saran);

        return array_slice($saran, 0, $batas);
    }

    public function saranQuery(): string
    {
        return self::PREFIX.'

SELECT DISTINCT ?nilai WHERE {
  { ?museum a sdp:Museum ; sdp:locatedInCity ?n . ?n rdfs:label ?nilai . }
  UNION
  { ?museum a sdp:Museum ; sdp:locatedInProvince ?n . ?n rdfs:label ?nilai . }
  UNION
  { ?museum a sdp:Museum ; sdp:hasTheme ?n . ?n rdfs:label ?nilai . }
  UNION
  { ?museum a sdp:Museum ; sdp:hasEra ?n . ?n rdfs:label ?nilai . }
}
ORDER BY ?nilai';
    }

    /**
     * Judul bab untuk satu nomor, dipakai sebagai keterangan hasil filter.
     */
    public function judulBab(int $nomor): ?string
    {
        foreach (ChapterQueries::DEFINITIONS as $index => $bab) {
            if ($index === $nomor) {
                return $bab['judul'];
            }
        }

        return null;
    }

    private function teks(mixed $nilai): string
    {
        return is_scalar($nilai) ? trim((string) $nilai) : '';
    }

    /**
     * Literal SPARQL huruf kecil yang aman untuk perbandingan `LCASE(STR(...))`.
     */
    private function literal(string $nilai): string
    {
        $nilai = str_replace(['"', '\\', "\r", "\n", "\t"], ' ', $nilai);

        return '"'.mb_strtolower(trim($nilai), 'UTF-8').'"';
    }
}
