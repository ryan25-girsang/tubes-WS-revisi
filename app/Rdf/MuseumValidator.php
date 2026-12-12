<?php

namespace App\Rdf;

/**
 * Memeriksa kualitas data museum sebelum dipindahkan ke ontologi/Turtle.
 *
 * Setiap temuan dikembalikan sebagai {@see Finding}. Tingkat `error` berarti
 * data tidak boleh lolos ke tahap berikutnya, sedangkan `warning` hanya perlu
 * diperiksa manusia.
 */
class MuseumValidator
{
    /** Pola penanda tarikh untuk `period` pameran maupun foto. */
    private const PERIOD_PATTERN = '/[0-9]|abad|era|masa|zaman|sebelum|sesudah|kini|modern|kolonial|prasejarah|megalitik|neolitik|paleolitik|klasik|perunggu|besi|kuno|purba/i';

    /** Batas kotak Sumatera untuk koordinat. */
    private const LAT_MIN = -6.5;

    private const LAT_MAX = 6.5;

    private const LON_MIN = 94;

    private const LON_MAX = 109;

    /** @var array<string, mixed> */
    private array $vocab;

    /**
     * @param  array<string, mixed>  $vocab  isi `data/vocabularies.json`
     */
    public function __construct(array $vocab)
    {
        $this->vocab = $vocab;
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array<int, Finding>
     */
    public function validate(array $records): array
    {
        $findings = [];

        $slugs = [];
        foreach ($records as $record) {
            $slug = $this->str($record['slug'] ?? null);
            if (! $this->blank($slug)) {
                $slugs[$slug] = true;
            }
        }

        $seen = [];

        foreach ($records as $record) {
            $slug = $this->str($record['slug'] ?? null);
            $label = $this->blank($slug) ? '(tanpa-slug)' : $slug;

            $this->validateIdentity($label, $slug, $seen, $findings);
            $this->validateText($label, $record, $findings);
            $this->validateVocabulary($label, $record, $findings);
            $this->validateNumbers($label, $record, $findings);
            $this->validateSources($label, $record, $findings);
            $this->validateGallery($label, $record, $findings);
            $this->validateExhibits($label, $record, $findings);
            $this->validateTypes($label, $record, $findings);
            $this->validateRelated($label, $slug, $record, $slugs, $findings);
            $this->validateVerification($label, $record, $findings);
        }

        return $findings;
    }

    /**
     * @param  array<int, Finding>  $findings
     */
    public static function hasErrors(array $findings): bool
    {
        foreach ($findings as $finding) {
            if ($finding->level === 'error') {
                return true;
            }
        }

        return false;
    }

    /**
     * Aturan 1: slug wajib ada dan tidak duplikat.
     *
     * @param  array<string, bool>  $seen
     * @param  array<int, Finding>  $findings
     */
    private function validateIdentity(string $label, string $slug, array &$seen, array &$findings): void
    {
        if ($this->blank($slug)) {
            $findings[] = new Finding($label, 'slug', 'error', 'slug kosong');

            return;
        }

        if (isset($seen[$slug])) {
            $findings[] = new Finding($label, 'slug', 'error', "slug duplikat: {$slug}");

            return;
        }

        $seen[$slug] = true;
    }

    /**
     * Aturan 2 dan 15: field wajib terisi dan teks bebas backslash.
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateText(string $label, array $record, array &$findings): void
    {
        foreach (['name', 'description', 'province', 'city'] as $field) {
            if ($this->blank($this->str($record[$field] ?? null))) {
                $findings[] = new Finding($label, $field, 'error', "{$field} kosong");
            }
        }

        $texts = [
            'name' => $record['name'] ?? null,
            'description' => $record['description'] ?? null,
        ];

        foreach ($this->list($record['history'] ?? null) as $index => $paragraph) {
            $texts["history[{$index}]"] = $paragraph;
        }

        foreach ($this->list($record['exhibits'] ?? null) as $index => $exhibit) {
            if (is_array($exhibit)) {
                $texts["exhibits[{$index}].description"] = $exhibit['description'] ?? null;
            }
        }

        foreach ($this->list($record['gallery'] ?? null) as $index => $photo) {
            if (is_array($photo)) {
                $texts["gallery[{$index}].background"] = $photo['background'] ?? null;
                $texts["gallery[{$index}].caption"] = $photo['caption'] ?? null;
            }
        }

        foreach ($texts as $field => $text) {
            if (str_contains($this->str($text), '\\')) {
                $findings[] = new Finding(
                    $label,
                    $field,
                    'error',
                    'mengandung backslash; parser Turtle EasyRdf tidak meng-unescape \\ dengan benar',
                );
            }
        }
    }

    /**
     * Aturan 3, 4, 5, 6 dan 12 (sebagian): kecocokan dengan kosakata.
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateVocabulary(string $label, array $record, array &$findings): void
    {
        $provinces = $this->vocabList('provinces');
        $province = $this->str($record['province'] ?? null);
        // Province kosong sudah dilaporkan oleh aturan 2; jangan gandakan temuan.
        if (! $this->blank($province) && ! in_array($province, $provinces, true)) {
            $findings[] = new Finding(
                $label,
                'province',
                'error',
                'provinsi di luar kosakata: '.$province,
            );
        }

        $themes = $this->list($record['themes'] ?? null);
        if ($themes === []) {
            $findings[] = new Finding($label, 'themes', 'error', 'themes kosong');
        }

        $themeVocab = $this->vocabList('themes');
        foreach ($themes as $index => $theme) {
            if (! in_array($theme, $themeVocab, true)) {
                $findings[] = new Finding($label, "themes[{$index}]", 'error', 'tema di luar kosakata: '.$this->str($theme));
            }
        }

        $era = $record['era'] ?? null;
        if ($era !== null && ! in_array($this->str($era), $this->vocabList('eras'), true)) {
            $findings[] = new Finding($label, 'era', 'error', 'era di luar kosakata: '.$this->str($era));
        }

        $chapter = $record['chapter'] ?? null;
        $chapterMax = count($this->vocabList('chapters'));
        if (! is_int($chapter) || $chapter < 1 || $chapter > $chapterMax) {
            $findings[] = new Finding(
                $label,
                'chapter',
                'error',
                "chapter harus bilangan bulat 1..{$chapterMax}, ditemukan: ".$this->describe($chapter),
            );
        }
    }

    /**
     * Aturan 7, 8 dan 13: angka yang harus wajar.
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateNumbers(string $label, array $record, array &$findings): void
    {
        $year = $record['establishedYear'] ?? null;
        if ($year !== null) {
            $thisYear = (int) date('Y');
            if (! is_int($year) || $year < 1000 || $year > $thisYear) {
                $findings[] = new Finding(
                    $label,
                    'establishedYear',
                    'error',
                    'tahun pendirian tidak wajar: '.$this->describe($year)." (harus 1000..{$thisYear})",
                );
            }
        }

        $lat = $record['latitude'] ?? null;
        $lon = $record['longitude'] ?? null;
        if ($lat !== null && $lon !== null) {
            $latOk = is_int($lat) || is_float($lat);
            $lonOk = is_int($lon) || is_float($lon);

            if (! $latOk || ! $lonOk
                || $lat < self::LAT_MIN || $lat > self::LAT_MAX
                || $lon < self::LON_MIN || $lon > self::LON_MAX) {
                $findings[] = new Finding(
                    $label,
                    'latitude/longitude',
                    'error',
                    'koordinat di luar Sumatera: '.$this->describe($lat).', '.$this->describe($lon),
                );
            }
        }

        $size = $record['collectionSize'] ?? null;
        if ($size !== null && (! is_int($size) || $size < 0)) {
            $findings[] = new Finding(
                $label,
                'collectionSize',
                'error',
                'collectionSize harus bilangan bulat >= 0, ditemukan: '.$this->describe($size),
            );
        }
    }

    /**
     * Aturan 9: sumber wajib memakai URL http(s).
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateSources(string $label, array $record, array &$findings): void
    {
        foreach ($this->list($record['sources'] ?? null) as $index => $source) {
            $url = is_array($source) ? $this->str($source['url'] ?? null) : '';
            if (! str_starts_with($url, 'http')) {
                $findings[] = new Finding(
                    $label,
                    "sources[{$index}].url",
                    'error',
                    'url sumber bukan http: '.($url === '' ? '(kosong)' : $url),
                );
            }
        }
    }

    /**
     * Aturan 10, 17, 18, 19 dan 21 (foto).
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateGallery(string $label, array $record, array &$findings): void
    {
        foreach ($this->list($record['gallery'] ?? null) as $index => $photo) {
            if (! is_array($photo)) {
                $photo = [];
            }

            $prefix = "gallery[{$index}]";

            if ($this->str($photo['src'] ?? null) === '') {
                $findings[] = new Finding($label, "{$prefix}.src", 'error', 'src foto kosong');
            }

            if ($this->str($photo['license'] ?? null) === '') {
                $findings[] = new Finding($label, "{$prefix}.license", 'warning', 'lisensi foto kosong');
            }

            if ($this->str($photo['sourceUrl'] ?? null) === '') {
                $findings[] = new Finding($label, "{$prefix}.sourceUrl", 'warning', 'sourceUrl foto kosong');
            }

            $background = $this->str($photo['background'] ?? null);
            $length = mb_strlen($background);
            if ($length < 220) {
                $findings[] = new Finding(
                    $label,
                    "{$prefix}.background",
                    'warning',
                    "background foto terlalu pendek: {$length} karakter (minimal 220)",
                );
            }

            if ($this->isEmpty($photo['detail'] ?? null)) {
                $findings[] = new Finding($label, "{$prefix}.detail", 'warning', 'detail foto kosong');
            }

            $this->validatePeriod($label, "{$prefix}.period", $photo['period'] ?? null, $findings);
        }
    }

    /**
     * Aturan 11, 20 dan 21 (pameran).
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateExhibits(string $label, array $record, array &$findings): void
    {
        foreach ($this->list($record['exhibits'] ?? null) as $index => $exhibit) {
            if (! is_array($exhibit)) {
                $exhibit = [];
            }

            $prefix = "exhibits[{$index}]";

            if ($this->str($exhibit['title'] ?? null) === '') {
                $findings[] = new Finding($label, "{$prefix}.title", 'error', 'judul pameran kosong');
            }

            $description = $this->str($exhibit['description'] ?? null);
            $length = mb_strlen($description);
            if ($length < 180) {
                $findings[] = new Finding(
                    $label,
                    "{$prefix}.description",
                    'warning',
                    "deskripsi pameran terlalu pendek: {$length} karakter (minimal 180)",
                );
            }

            $this->validatePeriod($label, "{$prefix}.period", $exhibit['period'] ?? null, $findings);
        }
    }

    /**
     * Aturan 21: `period` harus memuat penanda tarikh.
     *
     * @param  array<int, Finding>  $findings
     */
    private function validatePeriod(string $label, string $field, mixed $period, array &$findings): void
    {
        if (! is_string($period) || trim($period) === '') {
            return;
        }

        if (preg_match(self::PERIOD_PATTERN, $period) !== 1) {
            $findings[] = new Finding(
                $label,
                $field,
                'warning',
                "period tanpa penanda tarikh: {$period}",
            );
        }
    }

    /**
     * Aturan 12: tipe museum wajib dikenal dan tidak saling bertentangan.
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateTypes(string $label, array $record, array &$findings): void
    {
        $types = $this->list($record['types'] ?? null);
        if ($types === []) {
            $findings[] = new Finding($label, 'types', 'error', 'types kosong');
        }

        $typeVocab = $this->vocabList('museumTypes');
        foreach ($types as $index => $type) {
            if (! in_array($type, $typeVocab, true)) {
                $findings[] = new Finding($label, "types[{$index}]", 'error', 'tipe museum di luar kosakata: '.$this->str($type));
            }
        }

        if (in_array('StateMuseum', $types, true) && in_array('PrivateMuseum', $types, true)) {
            $findings[] = new Finding(
                $label,
                'types',
                'error',
                'StateMuseum dan PrivateMuseum tidak boleh bersamaan',
            );
        }
    }

    /**
     * Aturan 14: `relatedSlugs` tidak boleh menunjuk diri sendiri atau slug asing.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, bool>  $slugs
     * @param  array<int, Finding>  $findings
     */
    private function validateRelated(string $label, string $slug, array $record, array $slugs, array &$findings): void
    {
        if (! array_key_exists('relatedSlugs', $record)) {
            return;
        }

        $related = $this->list($record['relatedSlugs'] ?? null);
        if ($related === []) {
            return;
        }

        foreach ($related as $index => $target) {
            $target = $this->str($target);

            // Bandingkan dengan slug record, bukan label tampilan.
            if (! $this->blank($slug) && $target === $slug) {
                $findings[] = new Finding(
                    $label,
                    "relatedSlugs[{$index}]",
                    'error',
                    'relatedSlugs menunjuk diri sendiri',
                );

                continue;
            }

            if (! isset($slugs[$target])) {
                $findings[] = new Finding(
                    $label,
                    "relatedSlugs[{$index}]",
                    'error',
                    'relatedSlugs tidak ditemukan: '.($target === '' ? '(kosong)' : $target),
                );
            }
        }
    }

    /**
     * Aturan 16: status verifikasi yang belum tuntas hanya warning.
     *
     * @param  array<string, mixed>  $record
     * @param  array<int, Finding>  $findings
     */
    private function validateVerification(string $label, array $record, array &$findings): void
    {
        if ($this->str($record['verificationStatus'] ?? null) === 'perlu-verifikasi') {
            $findings[] = new Finding(
                $label,
                'verificationStatus',
                'warning',
                'status perlu-verifikasi: data belum ditelaah ulang',
            );
        }
    }

    /**
     * @return array<int, string>
     */
    private function vocabList(string $key): array
    {
        $value = $this->vocab[$key] ?? [];
        if (! is_array($value)) {
            return [];
        }

        if (array_is_list($value)) {
            return array_values(array_map(fn ($item) => is_scalar($item) ? (string) $item : '', $value));
        }

        // `chapters` berisi objek; hanya butuh jumlahnya.
        return array_values(array_map(fn ($item) => is_scalar($item) ? (string) $item : '', $value));
    }

    /**
     * @return array<int, mixed>
     */
    private function list(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values($value);
    }

    private function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * String yang hanya berisi whitespace dianggap kosong.
     */
    private function blank(string $value): bool
    {
        return trim($value) === '';
    }

    private function isEmpty(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (! $this->isEmpty($item)) {
                    return false;
                }
            }

            return true;
        }

        return $this->str($value) === '';
    }

    private function describe(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return gettype($value);
    }
}
