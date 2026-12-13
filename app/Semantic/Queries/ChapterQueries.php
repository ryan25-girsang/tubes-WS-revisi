<?php

namespace App\Semantic\Queries;

use App\Services\FusekiClient;

class ChapterQueries
{
    /**
     * Judul bab disimpan statis, bukan diambil dari graf, supaya alur pameran
     * tetap terbaca ketika Fuseki sedang tidak dapat dihubungi.
     */
    public const DEFINITIONS = [
        1 => ['judul' => 'Dari Pelabuhan ke Pedalaman', 'provinsi' => 'Aceh'],
        2 => ['judul' => 'Tanah Karo dan Danau Toba', 'provinsi' => 'Sumatera Utara'],
        3 => ['judul' => 'Jejak Kerajaan Melayu', 'provinsi' => 'Riau, Kepulauan Riau'],
        4 => ['judul' => 'Rumah Gadang dan Perang Padri', 'provinsi' => 'Sumatera Barat'],
        5 => ['judul' => 'Antara Batanghari dan Bukit Barisan', 'provinsi' => 'Jambi, Bengkulu'],
        6 => ['judul' => 'Sungai Musi dan Timah', 'provinsi' => 'Sumatera Selatan, Bangka Belitung'],
        7 => ['judul' => 'Gerbang Selat Sunda', 'provinsi' => 'Lampung'],
    ];

    public const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII'];

    public function __construct(private FusekiClient $fuseki)
    {
    }

    /**
     * Jumlah museum per bab, dihitung lewat GROUP BY di graf.
     *
     * @return array<int, int> indeks bab => jumlah museum
     */
    public function chapters(): array
    {
        $rows = $this->fuseki->query(self::chaptersQuery());

        $counts = [];
        foreach ($rows as $row) {
            $index = (int) ($row['index'] ?? 0);
            if ($index < 1) {
                continue;
            }

            $counts[$index] = (int) ($row['jumlah'] ?? 0);
        }

        return $counts;
    }

    public function chaptersQuery(): string
    {
        return <<<'SPARQL'
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT ?index (COUNT(DISTINCT ?museum) AS ?jumlah)
WHERE {
  ?museum a sdp:Museum ;
          sdp:chapter ?bab .
  ?bab sdp:chapterIndex ?index .
}
GROUP BY ?index
ORDER BY ?index
SPARQL;
    }

    /**
     * Bukti penalaran: `museum-negeri-aceh` hanya ditulis sebagai
     * `sdp:StateMuseum` di data, jadi `a sdp:Museum` adalah hasil reasoner.
     *
     * Subjek ditulis sebagai IRI penuh, bukan `res:museum-negeri-aceh`: Fuseki
     * 6.3.0 mengembalikan nol baris untuk prefixed name yang memuat garis miring
     * di nama lokalnya, dan ASK-nya akan menjawab `false` padahal triple-nya ada.
     */
    public function askProof(): bool
    {
        return $this->fuseki->ask(self::askProofQuery());
    }

    public function askProofQuery(): string
    {
        return <<<'SPARQL'
PREFIX sdp: <https://museumsumatera.id/ontology#>

ASK { <https://museumsumatera.id/resource/museum/museum-negeri-aceh> a sdp:Museum }
SPARQL;
    }

    /**
     * Tiga foto untuk hero beranda: museum bab pembuka, diambil dari graf
     * supaya gambar yang tampil selalu gambar yang benar-benar ada di data.
     *
     * @return array<int, array{url: string, nama: string, slug: string}>
     */
    public function heroImages(int $limit = 3): array
    {
        $rows = $this->fuseki->query(self::heroImagesQuery($limit));

        $images = [];
        foreach ($rows as $row) {
            $url = $row['url'] ?? '';
            $museum = $row['museum'] ?? '';
            if ($url === '' || $museum === '') {
                continue;
            }

            $images[] = [
                'url' => $url,
                'nama' => $row['nama'] ?? 'Museum Sumatera',
                'slug' => substr($museum, strrpos($museum, '/') + 1),
            ];
        }

        return $images;
    }

    public function heroImagesQuery(int $limit = 3): string
    {
        $limit = max(1, min(6, $limit));

        return <<<SPARQL
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT ?museum ?nama ?url
WHERE {
  ?museum a sdp:Museum ;
          rdfs:label ?nama ;
          sdp:chapter ?bab ;
          sdp:hasImage ?foto .
  ?bab sdp:chapterIndex 1 .
  ?foto sdp:imageIndex 1 ;
        sdp:imageUrl ?url .
}
ORDER BY ?nama
LIMIT {$limit}
SPARQL;
    }

    /**
     * Enam museum pilihan untuk beranda. Pilihannya dari graf, bukan daftar
     * tetap: museum yang punya lebih dari satu tema dianggap paling kaya
     * hubungannya, lalu diurutkan menurut nama supaya hasilnya tetap sama
     * setiap kali halaman dimuat.
     *
     * @return array<int, array{slug: string, nama: string, kota: string, provinsi: string, tema: array<int, string>, foto: string}>
     */
    public function featured(int $limit = 6): array
    {
        $rows = $this->fuseki->query(self::featuredQuery($limit));

        $museum = [];
        foreach ($rows as $row) {
            $iri = $row['museum'] ?? '';
            if ($iri === '') {
                continue;
            }

            $slug = substr($iri, strrpos($iri, '/') + 1);

            if (! isset($museum[$slug])) {
                $museum[$slug] = [
                    'slug' => $slug,
                    'nama' => $row['nama'] ?? 'Museum Sumatera',
                    'kota' => $row['kota'] ?? '',
                    'provinsi' => $row['provinsi'] ?? '',
                    'tema' => [],
                    'foto' => $row['foto'] ?? '',
                ];
            }

            $tema = $row['tema'] ?? '';
            if ($tema !== '' && ! in_array($tema, $museum[$slug]['tema'], true)) {
                $museum[$slug]['tema'][] = $tema;
            }

            if ($museum[$slug]['foto'] === '' && ($row['foto'] ?? '') !== '') {
                $museum[$slug]['foto'] = $row['foto'];
            }
        }

        // Yang menyentuh tema terbanyak tampil lebih dulu; nama sebagai
        // pemecah seri supaya urutannya sama setiap kali halaman dimuat.
        $museum = array_values($museum);
        usort($museum, function (array $a, array $b): int {
            return count($b['tema']) <=> count($a['tema'])
                ?: strcmp($a['nama'], $b['nama']);
        });

        return array_slice($museum, 0, $limit);
    }

    public function featuredQuery(int $limit = 6): string
    {
        $limit = max(1, min(12, $limit));

        return <<<SPARQL
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT ?museum ?nama ?kota ?provinsi ?tema ?foto
WHERE {
  ?museum a sdp:Museum ;
          rdfs:label ?nama ;
          sdp:hasTheme ?temaNode .
  OPTIONAL { ?museum sdp:locatedInCity ?kotaNode . ?kotaNode rdfs:label ?kota . }
  OPTIONAL { ?museum sdp:locatedInProvince ?provNode . ?provNode rdfs:label ?provinsi . }
  OPTIONAL {
    ?museum sdp:hasImage ?img .
    ?img sdp:imageIndex 1 ;
         sdp:imageUrl ?foto .
  }
  ?temaNode rdfs:label ?tema .
}
ORDER BY ?nama ?tema
LIMIT 120
SPARQL;
    }

    /**
     * Angka ringkas untuk papan statistik beranda: jumlah museum, provinsi,
     * dan tema. Dihitung dari graf supaya tidak ada angka yang ditulis tangan.
     *
     * @return array{museum: int, provinsi: int, tema: int, bab: int}
     */
    public function totals(): array
    {
        $rows = $this->fuseki->query(self::totalsQuery());
        $row = $rows[0] ?? [];

        return [
            'museum' => (int) ($row['museum'] ?? 0),
            'provinsi' => (int) ($row['provinsi'] ?? 0),
            'tema' => (int) ($row['tema'] ?? 0),
            'bab' => (int) ($row['bab'] ?? 0),
        ];
    }

    public function totalsQuery(): string
    {
        return <<<'SPARQL'
PREFIX sdp: <https://museumsumatera.id/ontology#>

SELECT
  (COUNT(DISTINCT ?museumNode) AS ?museum)
  (COUNT(DISTINCT ?provNode) AS ?provinsi)
  (COUNT(DISTINCT ?temaNode) AS ?tema)
  (COUNT(DISTINCT ?babNode) AS ?bab)
WHERE {
  ?museumNode a sdp:Museum .
  OPTIONAL { ?museumNode sdp:locatedInProvince ?provNode . }
  OPTIONAL { ?museumNode sdp:hasTheme ?temaNode . }
  OPTIONAL { ?museumNode sdp:chapter ?babNode . }
}
SPARQL;
    }
}
