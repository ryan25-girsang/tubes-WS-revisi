<?php

namespace App\Semantic\Queries;

/**
 * Pencarian yang menembus seluruh graf, bukan hanya kolom milik museum.
 *
 * `SearchFilter` hanya mencocokkan enam kolom museum. Padahal graf memuat 114
 * benda pameran, 4 kategori koleksi, 4 fasilitas, 75 foto, dan 7 bab. Kelas ini
 * menambahkan pencocokan ke node-node itu.
 *
 * Penting: pencocokan isi node memakai `EXISTS`, bukan join biasa. Join akan
 * menggandakan baris museum (satu museum dengan lima benda pameran menjadi lima
 * baris) dan memakan jatah `CatalogQueries::BATAS`, sehingga museum lain hilang
 * dari halaman. `EXISTS` hanya bertanya "ada node yang cocok?", lalu baris
 * museum tetap satu.
 *
 * Kelas ini sengaja tidak mengubah `SearchFilter`; ia hanya memakai dua method
 * publiknya, `bersihkan()` dan `pola()`, supaya escaping dan toleransi salah
 * ketik tetap satu sumber.
 */
final class PencarianGraf
{
    /**
     * Kolom milik museum. Semua variabel ini sudah terikat di query katalog.
     *
     * @var array<int, string>
     */
    private const KOLOM_MUSEUM = ['nama', 'kota', 'provinsi', 'tema', 'era', 'deskripsi', 'alamat', 'sejarah'];

    /**
     * Node anak museum beserta properti teks yang dicari.
     *
     * @var array<int, array{jalur: string, properti: array<int, string>}>
     */
    private const CAKUPAN = [
        [
            'jalur' => 'sdp:hasExhibit',
            'properti' => ['sdp:exhibitTitle', 'sdp:exhibitDescription', 'sdp:exhibitMaterial', 'sdp:exhibitOrigin', 'sdp:exhibitPeriod'],
        ],
        [
            'jalur' => 'sdp:hasCollection',
            'properti' => ['sdp:collectionCategory'],
        ],
        [
            'jalur' => 'sdp:hasFacility',
            'properti' => ['sdp:facilityName'],
        ],
        [
            'jalur' => 'sdp:hasImage',
            'properti' => ['sdp:imageTitle', 'sdp:imageCaption', 'sdp:imageBackground', 'sdp:imagePeriod', 'sdp:imageCredit'],
        ],
        [
            'jalur' => 'sdp:chapter',
            'properti' => ['sdp:chapterTitle'],
        ],
    ];

    /**
     * Potongan `FILTER(...)` siap tempel, atau string kosong bila kata kunci kosong.
     */
    public static function filter(?string $q): string
    {
        $kata = SearchFilter::bersihkan($q);

        if ($kata === '') {
            return '';
        }

        $nilai = mb_strtolower($kata, 'UTF-8');

        $pola = null;
        if (mb_strlen($nilai, 'UTF-8') >= SearchFilter::MIN_TOLERAN) {
            $pola = SearchFilter::pola($nilai);
            if ($pola === '') {
                $pola = null;
            }
        }

        $bagian = [];

        foreach (self::KOLOM_MUSEUM as $kolom) {
            $bagian[] = self::cocokTeks(self::ekspresi($kolom), $nilai, $pola);
        }

        foreach (self::CAKUPAN as $cakupan) {
            $union = [];
            foreach ($cakupan['properti'] as $properti) {
                $union[] = '{ ?node '.$properti.' ?teks }';
            }

            $bagian[] = 'EXISTS { ?museum '.$cakupan['jalur'].' ?node . '
                .implode(' UNION ', $union)
                .' FILTER('.self::cocokTeks('STR(?teks)', $nilai, $pola).') }';
        }

        $bagian[] = 'EXISTS { ?museum sdp:locatedInProvince ?prov . ?prov skos:altLabel ?teks . FILTER('
            .self::cocokTeks('STR(?teks)', $nilai, $pola).') }';

        return "FILTER(\n  ".implode("\n  ||\n  ", $bagian)."\n)";
    }

    /**
     * Satu syarat cocok: `CONTAINS` persis, ditambah `REGEX` toleran bila kata
     * kunci cukup panjang. Dipakai juga oleh query alasan cocok.
     */
    public static function cocokTeks(string $ekspresi, string $kata, ?string $pola): string
    {
        $teks = 'CONTAINS(LCASE('.$ekspresi.'), "'.$kata.'")';

        if ($pola !== null && $pola !== '') {
            $teks .= "\n  || REGEX(LCASE(".$ekspresi.'), "'.$pola.'")';
        }

        return $teks;
    }

    /** `?nama` selalu terikat, sisanya berasal dari OPTIONAL. */
    private static function ekspresi(string $variabel): string
    {
        $var = '?'.$variabel;

        if ($variabel === 'nama') {
            return 'STR('.$var.')';
        }

        return 'COALESCE(STR('.$var.'), "")';
    }
}
