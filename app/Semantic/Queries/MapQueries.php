<?php

namespace App\Semantic\Queries;

use App\Services\FusekiClient;

/**
 * Query untuk halaman Peta (P9: endpoint SPARQL dan triple pattern).
 *
 * Titik peta diambil dari graf lewat triple pattern, bukan dari daftar
 * koordinat yang ditulis di kode.
 *
 * Nama dibaca lewat `rdfs:label|sdp:name`: generator RDF menulis nama sebagai
 * `sdp:name`, sedangkan dokumen pembagian tugas menyebut `rdfs:label`.
 * Alternatif dua properti membuat halaman ini jalan pada keduanya.
 */
class MapQueries
{
    /** Query mentah, juga dipakai panel query di halaman. */
    public static function query(): string
    {
        return <<<'SPARQL'
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT DISTINCT ?museum ?nama ?lat ?lon ?kota WHERE {
  ?museum a sdp:Museum ; rdfs:label|sdp:name ?nama ;
          sdp:latitude ?lat ; sdp:longitude ?lon .
  OPTIONAL { ?museum sdp:locatedInCity ?kotaNode . ?kotaNode rdfs:label|sdp:name ?kota . }
}
ORDER BY LCASE(STR(?nama))
SPARQL;
    }

    /**
     * Titik peta: satu elemen per museum.
     *
     * Museum yang koordinatnya kosong atau tidak masuk akal dilewati,
     * tidak diganti 0: pin di laut lebih buruk daripada pin yang tidak muncul.
     *
     * @return array<int, array{slug: string, nama: string, kota: ?string, lat: float, lon: float}>
     *
     * @throws \RuntimeException kalau Fuseki tidak dapat dihubungi
     */
    public static function points(FusekiClient $fuseki): array
    {
        return self::normalize($fuseki->query(self::query()));
    }

    /**
     * Ubah baris hasil Fuseki menjadi titik peta yang bersih.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, array{slug: string, nama: string, kota: ?string, lat: float, lon: float}>
     */
    public static function normalize(array $rows): array
    {
        $points = [];

        foreach ($rows as $row) {
            $lat = $row['lat'] ?? '';
            $lon = $row['lon'] ?? '';

            if (! is_numeric($lat) || ! is_numeric($lon)) {
                continue;
            }

            $lat = (float) $lat;
            $lon = (float) $lon;

            if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
                continue;
            }

            $slug = self::slug($row['museum'] ?? '');
            $nama = trim($row['nama'] ?? '');

            if ($slug === '' || $nama === '') {
                continue;
            }

            // Satu museum cukup satu pin, walau ada baris ganda dari graf.
            if (isset($points[$slug])) {
                continue;
            }

            $kota = trim($row['kota'] ?? '');

            $points[$slug] = [
                'slug' => $slug,
                'nama' => $nama,
                'kota' => $kota === '' ? null : $kota,
                'lat' => $lat,
                'lon' => $lon,
            ];
        }

        return array_values($points);
    }

    /**
     * Slug = bagian terakhir IRI, baik `.../resource/museum-negeri-aceh`
     * (bentuk di dokumen) maupun `.../resource/museum/museum-negeri-aceh`
     * (bentuk yang ditulis generator RDF).
     */
    public static function slug(string $iri): string
    {
        $iri = rtrim($iri, '/');
        $pos = strrpos($iri, '/');

        return $pos === false ? $iri : substr($iri, $pos + 1);
    }
}
