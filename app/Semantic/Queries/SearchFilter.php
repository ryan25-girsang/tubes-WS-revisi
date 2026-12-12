<?php

namespace App\Semantic\Queries;

/**
 * Logika pencarian nama museum.
 *
 * Kelas ini hanya menghasilkan potongan SPARQL siap tempel. Ia tidak menjalankan
 * query dan tidak menyentuh Fuseki. Pemanggilnya adalah `CatalogQueries::catalog()`
 * milik Raymond, satu baris:
 *
 *     $filter .= SearchFilter::contains($q);
 *
 * Hasil pencarian tampil di halaman katalog, karena di repo lama pun hasil
 * pencarian adalah katalog yang difilter.
 */
class SearchFilter
{
    /** Batas panjang kata kunci. Bukan untuk keamanan, cuma supaya URL dan query tetap wajar. */
    public const MAX_LENGTH = 100;

    /**
     * Enam field teks yang dicocokkan, sama seperti `searchCatalogQuery` di repo lama.
     *
     * @var array<int, string>
     */
    public const FIELDS = ['nama', 'kota', 'provinsi', 'tema', 'era', 'deskripsi'];

    /**
     * Potongan FILTER untuk kata kunci tertentu, atau string kosong bila tidak ada
     * kata kunci yang bisa dicari.
     */
    public static function contains(?string $q): string
    {
        $kata = self::bersihkan($q);

        if ($kata === '') {
            return '';
        }

        // LCASE di kedua sisi supaya "Medan" dan "medan" memberi hasil sama.
        $nilai = mb_strtolower($kata, 'UTF-8');

        $bagian = [];
        foreach (self::FIELDS as $field) {
            $bagian[] = 'CONTAINS(LCASE('.self::ekspresi($field).'), '.self::literal($nilai).')';
        }

        return "FILTER(\n  ".implode(" ||\n  ", $bagian)."\n)";
    }

    /**
     * Bersihkan nilai dari URL sebelum ditempel ke query.
     *
     * Ini satu-satunya tempat escaping pencarian ditulis; pemanggil tidak perlu
     * meng-escape lagi. Tanpa ini, satu tanda kutip ganda di URL bisa merusak
     * query atau menyelipkan perintah SPARQL.
     */
    public static function bersihkan(?string $q): string
    {
        if ($q === null) {
            return '';
        }

        // Buang karakter yang merusak literal SPARQL, lalu rapikan spasi.
        $q = str_replace(['"', '\\', "\r", "\n", "\t"], ' ', $q);
        $q = preg_replace('/\s+/u', ' ', $q) ?? '';
        $q = trim($q);

        return mb_substr($q, 0, self::MAX_LENGTH, 'UTF-8');
    }

    /**
     * Ekspresi SPARQL untuk satu field.
     *
     * Lima dari enam field datang dari OPTIONAL. Kalau salah satunya unbound,
     * `STR()` mengembalikan error dan `CONTAINS` yang error membuat seluruh baris
     * museum hilang dari hasil, bukan cuma lewat. `COALESCE(..., "")` mengubah
     * unbound jadi string kosong sehingga museum tetap bisa cocok lewat field lain.
     *
     * `?nama` tidak memakai COALESCE karena `rdfs:label` selalu wajib ada.
     */
    private static function ekspresi(string $field): string
    {
        $variabel = '?'.$field;

        if ($field === 'nama') {
            return 'STR('.$variabel.')';
        }

        return 'COALESCE(STR('.$variabel.'), "")';
    }

    /** Literal SPARQL yang aman untuk nilai yang sudah dibersihkan. */
    private static function literal(string $nilai): string
    {
        return '"'.$nilai.'"';
    }
}
