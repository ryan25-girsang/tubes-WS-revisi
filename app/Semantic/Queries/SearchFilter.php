<?php

namespace App\Semantic\Queries;

/**
 * Logika pencarian nama museum, termasuk toleransi salah ketik ringan.
 *
 * Kelas ini hanya menghasilkan potongan SPARQL siap tempel. Ia tidak menjalankan
 * query dan tidak menyentuh Fuseki. Pemanggilnya adalah `CatalogQueries::catalog()`
 * milik Raymond, satu baris:
 *
 *     $filter .= SearchFilter::contains($q);
 *
 * Hasil pencarian tampil di halaman katalog, karena di repo lama pun hasil
 * pencarian adalah katalog yang difilter.
 *
 * Dua lapis pencocokan dijalankan sekaligus:
 *
 * 1. `CONTAINS` — kata kunci muncul apa adanya di dalam field. Ini yang menangani
 *    pencarian normal dan cepat.
 * 2. `REGEX` toleran — tiap huruf kata kunci boleh diselingi paling banyak satu
 *    huruf lain, dan harus cocok mulai awal kata. Ini yang menangani salah ketik
 *    seperti "ach" untuk "Aceh" atau "smtr" untuk "Sumatera".
 *
 * Catatan: SPARQL memakai `REGEX`, bukan `REGEXP` (itu sintaks SQL). Jena juga
 * tidak mendukung `\b` maupun grup non-capturing, jadi awal kata ditandai
 * dengan `(^| )` dan grup biasa.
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

    /** Jumlah huruf lain yang boleh menyelip di antara dua huruf kata kunci. */
    public const SELINGI = 1;

    /**
     * Panjang minimal kata kunci untuk pencocokan toleran.
     *
     * Di bawah ini, pola toleran terlalu longgar: satu huruf "a" akan cocok dengan
     * hampir semua nama museum, dan dua huruf masih memunculkan banyak hasil
     * melenceng. Pencarian pendek tetap dilayani `CONTAINS` yang persis.
     */
    public const MIN_TOLERAN = 3;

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
            $ekspresi = self::ekspresi($field);

            // Lapis 1: cocok persis. Cepat dan selalu dipakai.
            $bagian[] = 'CONTAINS(LCASE('.$ekspresi.'), '.self::literal($nilai).')';
        }

        // Lapis 2: toleran salah ketik. Hanya untuk kata kunci yang cukup panjang,
        // supaya tidak memunculkan semua museum.
        $pola = self::pola($nilai);
        if ($pola !== '' && mb_strlen($nilai, 'UTF-8') >= self::MIN_TOLERAN) {
            foreach (self::FIELDS as $field) {
                $bagian[] = 'REGEX(LCASE('.self::ekspresi($field).'), '.self::literal($pola).')';
            }
        }

        return "FILTER(\n  ".implode(" ||\n  ", $bagian)."\n)";
    }

    /**
     * Pola regex toleran untuk salah ketik ringan.
     *
     * Aturannya:
     * - Pencocokan harus mulai dari awal kata (`(^| )`).
     * - Setiap huruf boleh diselingi paling banyak `SELINGI` huruf lain,
     *   menangani huruf yang hilang ("ach" untuk "Aceh").
     * - Huruf yang berulang di kata kunci dirapatkan jadi satu, dan huruf
     *   terakhir boleh berulang, menangani huruf berlebih ("acehh" untuk "Aceh").
     *
     * Contoh untuk "aceh": `(^| )a.{0,1}c.{0,1}e.{0,1}h+`
     */
    public static function pola(string $kata): string
    {
        $huruf = preg_split('//u', $kata, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($huruf === []) {
            return '';
        }

        // Rapatkan huruf kembar berurutan: "acehh" -> "aceh".
        $rapat = [];
        foreach ($huruf as $h) {
            if ($rapat === [] || end($rapat) !== $h) {
                $rapat[] = $h;
            }
        }

        $terakhir = array_pop($rapat);

        $bagian = array_map(
            fn (string $h): string => preg_quote($h, '/'),
            $rapat,
        );

        $pola = $bagian === []
            ? preg_quote($terakhir, '/').'+'
            : implode('.{0,'.self::SELINGI.'}', $bagian)
                .'.{0,'.self::SELINGI.'}'.preg_quote($terakhir, '/').'+';

        return '(^| )'.$pola;
    }

    /**
     * Karakter yang tidak mungkin muncul di nama museum. Kata kunci yang memuat
     * salah satunya dianggap bukan pencarian nama, jadi tidak dipakai sebagai pola
     * regex — hanya dibersihkan lalu dicocokkan dengan CONTAINS.
     *
     * @var array<int, string>
     */
    private const KARAKTER_ASING = ['-', '+', '=', '/', '\\', '<', '>', ';', ':', '!', '@', '#', '%', '&', '~', '`', "'"];

    /**
     * Kata yang selalu muncul di percobaan injeksi dan tidak pernah jadi nama
     * museum. Dicocokkan per token utuh, bukan substring, supaya "Or" di
     * "Museum Orde" tidak ikut terbuang.
     *
     * @var array<int, string>
     */
    private const KATA_TERLARANG = ['or', 'and', 'not', 'select', 'insert', 'delete', 'drop', 'union', 'where', 'filter', 'true', 'false', 'null'];

    /**
     * Bersihkan nilai dari URL sebelum ditempel ke query.
     *
     * Ini satu-satunya tempat escaping pencarian ditulis; pemanggil tidak perlu
     * meng-escape lagi. Ada tiga hal yang dibuang:
     *
     * 1. Karakter yang merusak literal SPARQL: `"`, `\`, dan baris baru.
     * 2. Karakter khusus regex (`.*+?[](){}|^$`), karena kata kunci dipakai
     *    sebagai pola REGEX. Tanpa ini, kata seperti `.*` atau `[a-z]+` membuat
     *    Fuseki menolak query dengan status 400 dan halaman jadi error 500.
     * 3. Spasi berlebih dan panjang yang tak masuk akal.
     */
    public static function bersihkan(?string $q): string
    {
        if ($q === null) {
            return '';
        }

        // Karakter yang merusak literal SPARQL.
        $q = str_replace(['"', '\\', "\r", "\n", "\t"], ' ', $q);

        // Karakter khusus regex diganti spasi, bukan dibuang, supaya "a.b" tetap
        // terbaca sebagai dua kata dan bukan "ab".
        $q = preg_replace('/[.*+?\[\](){}|^$\/]/u', ' ', $q) ?? '';

        // Buang token yang memuat karakter mustahil ada di nama museum, mis. sisa
        // "a z" dari "[a-z]+" atau "OR 1=1" dari percobaan injeksi. Hasilnya
        // string kosong, sehingga tidak ada FILTER sama sekali.
        $token = preg_split('/\s+/u', trim($q)) ?: [];
        $token = array_values(array_filter($token, function (string $t): bool {
            if ($t === '') {
                return false;
            }

            // Token yang seluruhnya angka atau tanda baca bukan bagian nama museum.
            if (! preg_match('/\p{L}/u', $t)) {
                return false;
            }

            if (in_array(mb_strtolower($t, 'UTF-8'), self::KATA_TERLARANG, true)) {
                return false;
            }

            foreach (self::KARAKTER_ASING as $k) {
                if (str_contains($t, $k)) {
                    return false;
                }
            }

            return true;
        }));

        $q = implode(' ', $token);

        return mb_substr(trim($q), 0, self::MAX_LENGTH, 'UTF-8');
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
