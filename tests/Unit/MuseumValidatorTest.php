<?php

namespace Tests\Unit;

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
}
