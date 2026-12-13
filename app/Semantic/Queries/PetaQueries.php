<?php

namespace App\Semantic\Queries;

use App\Services\FusekiClient;

/**
 * Query titik museum untuk halaman peta.
 *
 * Hanya museum yang punya `sdp:latitude` dan `sdp:longitude` yang diambil, dan
 * keduanya ditulis sebagai triple wajib (bukan OPTIONAL). Museum tanpa koordinat
 * harus hilang dari peta, bukan digambar di (0,0) — titik itu jatuh di Teluk
 * Guinea dan terlihat seperti museum di Afrika.
 */
class PetaQueries
{
    private const PREFIX = <<<'SPARQL'
PREFIX sdp:  <https://museumsumatera.id/ontology#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
SPARQL;

    public function __construct(private FusekiClient $fuseki) {}

    /**
     * @param  array{province?: string|null, chapter?: int|string|null}  $filter
     * @return array<int, array{slug: string, nama: string, kota: string, provinsi: string, tema: array<int, string>, bab: int|null, lat: float, lon: float}>
     */
    public function titik(array $filter = []): array
    {
        $baris = $this->fuseki->query($this->titikQuery($filter));

        $titik = [];
        foreach ($baris as $r) {
            $iri = $r['museum'] ?? '';
            $lat = $r['lat'] ?? null;
            $lon = $r['lon'] ?? null;

            if ($iri === '' || ! is_numeric($lat) || ! is_numeric($lon)) {
                continue;
            }

            $slug = substr($iri, strrpos($iri, '/') + 1);

            if (! isset($titik[$slug])) {
                $titik[$slug] = [
                    'slug' => $slug,
                    'nama' => $r['nama'] ?? '',
                    'kota' => $r['kota'] ?? '',
                    'provinsi' => $r['provinsi'] ?? '',
                    'tema' => [],
                    'bab' => isset($r['bab']) && $r['bab'] !== null ? (int) $r['bab'] : null,
                    'lat' => (float) $lat,
                    'lon' => (float) $lon,
                ];
            }

            $tema = $r['tema'] ?? '';
            if ($tema !== '' && $tema !== null && ! in_array($tema, $titik[$slug]['tema'], true)) {
                $titik[$slug]['tema'][] = $tema;
            }
        }

        $titik = array_values($titik);
        usort($titik, fn (array $a, array $b): int => strcmp($a['nama'], $b['nama']));

        return $titik;
    }

    /**
     * @param  array{province?: string|null, chapter?: int|string|null}  $filter
     */
    public function titikQuery(array $filter = []): string
    {
        $kondisi = '';

        $provinsi = is_scalar($filter['province'] ?? null) ? trim((string) $filter['province']) : '';
        if ($provinsi !== '') {
            $provinsi = mb_strtolower(str_replace(['"', '\\', "\r", "\n"], ' ', $provinsi), 'UTF-8');
            $kondisi .= "\n  FILTER(LCASE(STR(?provinsi)) = \"{$provinsi}\")";
        }

        $chapter = $filter['chapter'] ?? null;
        if (is_int($chapter) || (is_string($chapter) && ctype_digit(trim($chapter)))) {
            $kondisi .= "\n  FILTER(?bab = ".max(1, (int) $chapter).')';
        }

        return self::PREFIX.'

SELECT ?museum ?nama ?kota ?provinsi ?tema ?bab ?lat ?lon
WHERE {
  ?museum a sdp:Museum ;
          rdfs:label ?nama ;
          sdp:latitude ?lat ;
          sdp:longitude ?lon .

  OPTIONAL { ?museum sdp:locatedInCity ?kotaNode . ?kotaNode rdfs:label ?kota . }
  OPTIONAL { ?museum sdp:locatedInProvince ?provNode . ?provNode rdfs:label ?provinsi . }
  OPTIONAL { ?museum sdp:hasTheme ?temaNode . ?temaNode rdfs:label ?tema . }
  OPTIONAL { ?museum sdp:chapter ?babNode . ?babNode sdp:chapterIndex ?bab . }
  '.$kondisi.'
}
ORDER BY ?nama';
    }

    /**
     * Petakan latitude/longitude ke koordinat SVG memakai kotak batas di config.
     *
     * Hasilnya dijepit ke dalam viewBox: koordinat di luar kotak batas (data
     * salah, atau museum di luar Sumatera) tetap tampil di tepi, tidak menghilang
     * ke luar kanvas.
     *
     * @return array{x: float, y: float}
     */
    public function proyeksi(float $lat, float $lon): array
    {
        $bbox = (array) config('museum.peta.bbox', [
            'lat_min' => -6.2, 'lat_max' => 6.2, 'lon_min' => 94.5, 'lon_max' => 106.5,
        ]);
        [$x0, $y0, $lebar, $tinggi] = (array) config('museum.peta.viewbox', [0, 0, 600, 720]);

        $latMin = (float) ($bbox['lat_min'] ?? -6.2);
        $latMax = (float) ($bbox['lat_max'] ?? 6.2);
        $lonMin = (float) ($bbox['lon_min'] ?? 94.5);
        $lonMax = (float) ($bbox['lon_max'] ?? 106.5);

        $selisihLon = $lonMax - $lonMin;
        $selisihLat = $latMax - $latMin;

        $x = $selisihLon === 0.0 ? 0.0 : ($lon - $lonMin) / $selisihLon * (float) $lebar;
        $y = $selisihLat === 0.0 ? 0.0 : ($latMax - $lat) / $selisihLat * (float) $tinggi;

        return [
            'x' => round(max(0.0, min((float) $lebar, (float) $x0 + $x)), 2),
            'y' => round(max(0.0, min((float) $tinggi, (float) $y0 + $y)), 2),
        ];
    }
}
