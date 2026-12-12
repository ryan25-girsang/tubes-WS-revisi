<?php

namespace Tests\Unit;

use App\Rdf\Finding;
use App\Rdf\MuseumValidator;
use PHPUnit\Framework\TestCase;

class MuseumValidatorTest extends TestCase
{
    private function vocab(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../data/vocabularies.json'), true);
    }

    private function record(array $override = []): array
    {
        return array_merge([
            'slug' => 'museum-uji',
            'name' => 'Museum Uji',
            'city' => 'Banda Aceh',
            'province' => 'Aceh',
            'themes' => ['etnografi'],
            'era' => 'kolonial',
            'establishedYear' => 1915,
            'address' => 'Jl. Uji No. 1',
            'latitude' => 5.5483,
            'longitude' => 95.3238,
            'description' => 'Deskripsi museum uji.',
            'imageUrl' => null,
            'officialUrl' => null,
            'admissionNote' => null,
            'chapter' => 1,
            'verificationStatus' => 'terverifikasi',
            'history' => [],
            'exhibits' => [],
            'gallery' => [],
            'sources' => [],
            'types' => ['StateMuseum'],
            'collections' => [],
            'facilities' => [],
            'collectionSize' => null,
        ], $override);
    }

    /**
     * Menjalankan validator atas satu record dan mengembalikan temuannya.
     *
     * @return array<int, Finding>
     */
    private function periksa(array $override = []): array
    {
        return (new MuseumValidator($this->vocab()))->validate([$this->record($override)]);
    }

    /**
     * @param  array<int, Finding>  $findings
     * @return array<int, Finding>
     */
    private function temuan(array $findings, string $field, string $level): array
    {
        return array_values(array_filter(
            $findings,
            fn (Finding $f) => $f->field === $field && $f->level === $level,
        ));
    }

    /**
     * @param  array<int, Finding>  $findings
     */
    private function assertAdaTemuan(array $findings, string $field, string $level): void
    {
        $this->assertNotEmpty(
            $this->temuan($findings, $field, $level),
            "Tidak ada temuan {$level} pada field {$field}. Temuan: ".implode(' | ', array_map('strval', $findings)),
        );
    }

    /**
     * @param  array<int, Finding>  $findings
     */
    private function assertBackslashError(array $findings, string $field): void
    {
        $matching = $this->temuan($findings, $field, 'error');
        $this->assertNotEmpty(
            $matching,
            "Tidak ada error backslash pada field {$field}. Temuan: ".implode(' | ', array_map('strval', $findings)),
        );
        $this->assertStringContainsString('backslash', $matching[0]->message);
    }

    /**
     * Satu foto yang lolos semua aturan warning/error, untuk dipakai sebagai basis override.
     */
    private function foto(array $override = []): array
    {
        return array_merge([
            'src' => '/images/museums/museum-uji/1.jpg',
            'caption' => 'Foto museum uji',
            'license' => 'CC BY-SA 4.0',
            'sourceUrl' => 'https://commons.wikimedia.org/wiki/File%3AUji.jpg',
            'background' => str_repeat('Latar belakang foto museum uji yang cukup panjang. ', 6),
            'period' => 'abad ke-19',
            'detail' => ['Butir pertama.', 'Butir kedua.'],
        ], $override);
    }

    /**
     * Satu pameran yang lolos semua aturan warning/error, untuk dipakai sebagai basis override.
     */
    private function pameran(array $override = []): array
    {
        return array_merge([
            'title' => 'Pameran Uji',
            'description' => str_repeat('Deskripsi pameran uji yang cukup panjang untuk melewati ambang. ', 4),
            'period' => 'abad ke-19',
        ], $override);
    }

    public function test_data_sah_tidak_menghasilkan_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record()]);
        $errors = array_filter($findings, fn ($f) => $f->level === 'error');
        $this->assertCount(0, $errors, implode("\n", $errors));
        $this->assertFalse(MuseumValidator::hasErrors($findings));
    }

    public function test_slug_duplikat_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(), $this->record()]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertStringContainsString('duplikat', strtolower(implode(' ', array_map('strval', $findings))));
    }

    public function test_provinsi_di_luar_kosakata_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['province' => 'Jawa Barat'])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_tema_di_luar_kosakata_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['themes' => ['kriptozoologi']])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_bab_di_luar_rentang_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['chapter' => 8])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_tahun_tidak_wajar_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['establishedYear' => 999])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_koordinat_di_luar_sumatera_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['latitude' => -8.65, 'longitude' => 115.21])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_sumber_bukan_http_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record([
            'history' => ['Satu paragraf.'],
            'sources' => [['label' => 'Buku', 'url' => 'bukan-url']],
        ])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_foto_tanpa_src_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record([
            'gallery' => [['src' => '', 'license' => 'CC BY', 'sourceUrl' => 'https://x.example']],
        ])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_pameran_tanpa_judul_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record([
            'exhibits' => [['title' => '', 'description' => 'Ada isi.']],
        ])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_state_dan_private_bersamaan_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['types' => ['StateMuseum', 'PrivateMuseum']])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_perlu_verifikasi_adalah_warning_bukan_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['verificationStatus' => 'perlu-verifikasi'])]);
        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertNotEmpty(array_filter($findings, fn ($f) => $f->level === 'warning'));
    }

    public function test_backslash_dalam_teks_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record([
            'description' => 'Ada backslash \\ di sini.',
        ])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_related_slug_menunjuk_diri_sendiri_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['relatedSlugs' => ['museum-uji']])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_related_slug_tidak_ditemukan_adalah_error(): void
    {
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate([$this->record(['relatedSlugs' => ['tidak-ada']])]);
        $this->assertTrue(MuseumValidator::hasErrors($findings));
    }

    public function test_data_asli_lolos_tanpa_error(): void
    {
        $records = json_decode(file_get_contents(__DIR__.'/../../data/museums.json'), true);
        $v = new MuseumValidator($this->vocab());
        $findings = $v->validate($records);
        $errors = array_filter($findings, fn ($f) => $f->level === 'error');
        $this->assertCount(0, $errors, implode("\n", array_map('strval', $errors)));
    }

    // ---------------------------------------------------------------------
    // Review round 1 - aturan yang belum terbukti bisa gagal.
    // ---------------------------------------------------------------------

    public function test_slug_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['slug' => '']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'slug', 'error');
        $this->assertStringContainsString('kosong', $this->temuan($findings, 'slug', 'error')[0]->message);
    }

    public function test_name_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['name' => '']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'name', 'error');
    }

    public function test_description_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['description' => '']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'description', 'error');
    }

    public function test_province_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['province' => '']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'province', 'error');
    }

    public function test_city_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['city' => '']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'city', 'error');
    }

    public function test_themes_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['themes' => []]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'themes', 'error');
    }

    public function test_era_di_luar_kosakata_adalah_error(): void
    {
        $findings = $this->periksa(['era' => 'masa-depan']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'era', 'error');
        $this->assertStringContainsString('era di luar kosakata', $this->temuan($findings, 'era', 'error')[0]->message);
    }

    public function test_latitude_di_luar_sumatera_adalah_error(): void
    {
        // Longitude tetap wajar, hanya sumbu lintang yang menyimpang.
        $findings = $this->periksa(['latitude' => -8.65, 'longitude' => 95.3238]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'latitude/longitude', 'error');
    }

    public function test_longitude_di_luar_sumatera_adalah_error(): void
    {
        // Latitude tetap wajar, hanya sumbu bujur yang menyimpang.
        $findings = $this->periksa(['latitude' => 5.5483, 'longitude' => 115.21]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'latitude/longitude', 'error');
    }

    public function test_types_kosong_adalah_error(): void
    {
        $findings = $this->periksa(['types' => []]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'types', 'error');
        $this->assertStringContainsString('types kosong', $this->temuan($findings, 'types', 'error')[0]->message);
    }

    public function test_tipe_museum_di_luar_kosakata_adalah_error(): void
    {
        $findings = $this->periksa(['types' => ['MuseumKotak']]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'types[0]', 'error');
        $this->assertStringContainsString('tipe museum di luar kosakata', $this->temuan($findings, 'types[0]', 'error')[0]->message);
    }

    public function test_collection_size_negatif_adalah_error(): void
    {
        $findings = $this->periksa(['collectionSize' => -1]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'collectionSize', 'error');
    }

    public function test_collection_size_bukan_bilangan_bulat_adalah_error(): void
    {
        $findings = $this->periksa(['collectionSize' => '6038']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'collectionSize', 'error');
    }

    public function test_backslash_di_name_adalah_error(): void
    {
        $findings = $this->periksa(['name' => 'Museum \\ Uji']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertBackslashError($findings, 'name');
    }

    public function test_backslash_di_history_adalah_error(): void
    {
        $findings = $this->periksa(['history' => ['Paragraf pertama.', 'Ada \\ di paragraf kedua.']]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertBackslashError($findings, 'history[1]');
    }

    public function test_backslash_di_deskripsi_pameran_adalah_error(): void
    {
        $findings = $this->periksa([
            'exhibits' => [$this->pameran(['description' => 'Deskripsi dengan \\ di dalamnya.'])],
        ]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertBackslashError($findings, 'exhibits[0].description');
    }

    public function test_backslash_di_background_foto_adalah_error(): void
    {
        $findings = $this->periksa([
            'gallery' => [$this->foto(['background' => str_repeat('Latar belakang foto museum uji. ', 6).'Ada \\ di sini.'])],
        ]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertBackslashError($findings, 'gallery[0].background');
    }

    public function test_backslash_di_caption_foto_adalah_error(): void
    {
        $findings = $this->periksa([
            'gallery' => [$this->foto(['caption' => 'Caption dengan \\ di dalamnya'])],
        ]);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertBackslashError($findings, 'gallery[0].caption');
    }

    public function test_lisensi_foto_kosong_adalah_warning_bukan_error(): void
    {
        $findings = $this->periksa(['gallery' => [$this->foto(['license' => ''])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'gallery[0].license', 'warning');
        $this->assertStringContainsString('lisensi', $this->temuan($findings, 'gallery[0].license', 'warning')[0]->message);
    }

    public function test_source_url_foto_kosong_adalah_warning_bukan_error(): void
    {
        $findings = $this->periksa(['gallery' => [$this->foto(['sourceUrl' => ''])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'gallery[0].sourceUrl', 'warning');
    }

    public function test_background_foto_pendek_adalah_warning(): void
    {
        $findings = $this->periksa(['gallery' => [$this->foto(['background' => 'Terlalu pendek.'])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'gallery[0].background', 'warning');
        $this->assertStringContainsString('terlalu pendek', $this->temuan($findings, 'gallery[0].background', 'warning')[0]->message);
    }

    public function test_detail_foto_kosong_adalah_warning(): void
    {
        $findings = $this->periksa(['gallery' => [$this->foto(['detail' => []])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'gallery[0].detail', 'warning');
    }

    public function test_deskripsi_pameran_pendek_adalah_warning(): void
    {
        $findings = $this->periksa(['exhibits' => [$this->pameran(['description' => 'Terlalu pendek.'])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'exhibits[0].description', 'warning');
        $this->assertStringContainsString('terlalu pendek', $this->temuan($findings, 'exhibits[0].description', 'warning')[0]->message);
    }

    public function test_period_pameran_tanpa_penanda_tarikh_adalah_warning(): void
    {
        $findings = $this->periksa(['exhibits' => [$this->pameran(['period' => 'tanpa penanda tarikh'])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'exhibits[0].period', 'warning');
        $this->assertStringContainsString('tanpa penanda tarikh', $this->temuan($findings, 'exhibits[0].period', 'warning')[0]->message);
    }

    public function test_period_foto_tanpa_penanda_tarikh_adalah_warning(): void
    {
        $findings = $this->periksa(['gallery' => [$this->foto(['period' => 'tanpa penanda tarikh'])]]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'gallery[0].period', 'warning');
        $this->assertStringContainsString('tanpa penanda tarikh', $this->temuan($findings, 'gallery[0].period', 'warning')[0]->message);
    }

    public function test_period_dengan_penanda_tarikh_tidak_menghasilkan_warning(): void
    {
        $findings = $this->periksa([
            'exhibits' => [$this->pameran(['period' => 'abad ke-19'])],
            'gallery' => [$this->foto(['period' => 'dibangun 1981'])],
        ]);

        $this->assertFalse(MuseumValidator::hasErrors($findings));
        $this->assertCount(0, $this->temuan($findings, 'exhibits[0].period', 'warning'));
        $this->assertCount(0, $this->temuan($findings, 'gallery[0].period', 'warning'));
    }

    // ---------------------------------------------------------------------
    // Review round 1 - invarian yang harus dikunci.
    // ---------------------------------------------------------------------

    public function test_to_string_finding_memakai_pemisah_titik_tengah(): void
    {
        $this->assertSame(
            '[error] museum-uji · name: pesan',
            (string) new Finding('museum-uji', 'name', 'error', 'pesan'),
        );
        $this->assertSame(
            '[warning] museum-uji · name: pesan',
            (string) new Finding('museum-uji', 'name', 'warning', 'pesan'),
        );
        // Pemisahnya persis U+00B7 (MIDDLE DOT), bukan tanda hubung atau titik biasa.
        $this->assertStringContainsString("\u{00B7}", (string) new Finding('a', 'b', 'error', 'c'));
    }

    public function test_data_asli_menghasilkan_tepat_empat_warning_perlu_verifikasi(): void
    {
        $records = json_decode(file_get_contents(__DIR__.'/../../data/museums.json'), true);
        $findings = (new MuseumValidator($this->vocab()))->validate($records);

        $errors = array_filter($findings, fn ($f) => $f->level === 'error');
        $warnings = array_values(array_filter($findings, fn ($f) => $f->level === 'warning'));

        $this->assertCount(0, $errors, implode("\n", array_map('strval', $errors)));
        $this->assertCount(4, $warnings, implode("\n", array_map('strval', $warnings)));

        foreach ($warnings as $warning) {
            $this->assertSame('verificationStatus', $warning->field);
            $this->assertStringContainsString('perlu-verifikasi', $warning->message);
        }

        $this->assertSame(
            [
                'museum-sisingamangaraja-xii',
                'museum-siginjai',
                'rumah-pengasingan-bung-karno',
                'museum-purbakala-pugung-raharjo',
            ],
            array_map(fn ($w) => $w->slug, $warnings),
        );
    }

    // ---------------------------------------------------------------------
    // Review round 1 - cacat perilaku.
    // ---------------------------------------------------------------------

    public function test_province_kosong_tidak_juga_dilaporkan_di_luar_kosakata(): void
    {
        $findings = $this->periksa(['province' => '']);
        $provinceFindings = array_values(array_filter(
            $findings,
            fn ($f) => $f->field === 'province',
        ));

        $this->assertCount(1, $provinceFindings, implode(' | ', array_map('strval', $provinceFindings)));
        $this->assertStringContainsString('kosong', $provinceFindings[0]->message);
        $this->assertStringNotContainsString('di luar kosakata', $provinceFindings[0]->message);
    }

    public function test_string_hanya_whitespace_dianggap_kosong(): void
    {
        $findings = $this->periksa(['name' => '   ', 'slug' => '   ', 'city' => '   ']);

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertAdaTemuan($findings, 'name', 'error');
        $this->assertAdaTemuan($findings, 'slug', 'error');
        $this->assertAdaTemuan($findings, 'city', 'error');
    }

    public function test_related_slug_tidak_memakai_label_tanpa_slug_sebagai_self_reference(): void
    {
        $findings = $this->periksa(['slug' => '', 'relatedSlugs' => ['(tanpa-slug)']]);
        $pesan = implode(' | ', array_map('strval', $findings));

        $this->assertTrue(MuseumValidator::hasErrors($findings));
        $this->assertStringNotContainsString('menunjuk diri sendiri', $pesan);
        $this->assertStringContainsString('tidak ditemukan', $pesan);
    }
}
