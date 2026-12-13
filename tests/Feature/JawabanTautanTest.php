<?php

namespace Tests\Feature;

use App\Support\JawabanTautan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class JawabanTautanTest extends TestCase
{
    #[Test]
    public function nama_museum_dibungkus_tautan_ke_halaman_detail(): void
    {
        $html = JawabanTautan::render(
            'Museum yang terkait dengan Museum Negeri Jambi (relasi eksplisit): Museum Siginjai.',
            ['Museum Siginjai' => 'museum-siginjai', 'Museum Negeri Jambi' => 'museum-negeri-jambi'],
        );

        $this->assertStringContainsString(
            '<a href="/museum/museum-siginjai">Museum Siginjai</a>',
            $html,
        );
        $this->assertStringContainsString(
            '<a href="/museum/museum-negeri-jambi">Museum Negeri Jambi</a>',
            $html,
        );
    }

    #[Test]
    public function label_terpanjang_diproses_lebih_dulu_sehingga_tidak_terpotong(): void
    {
        $html = JawabanTautan::render(
            'Museum Negeri Jambi dan Museum Jambi.',
            ['Museum Negeri Jambi' => 'museum-negeri-jambi', 'Museum Jambi' => 'museum-jambi'],
        );

        $this->assertStringContainsString('href="/museum/museum-negeri-jambi">Museum Negeri Jambi</a>', $html);
        $this->assertStringContainsString('href="/museum/museum-jambi">Museum Jambi</a>', $html);
        $this->assertStringNotContainsString('Museum Negeri <a', $html);
    }

    #[Test]
    public function teks_tetap_di_escape_sehingga_tag_html_tidak_dieksekusi(): void
    {
        $html = JawabanTautan::render(
            '<script>alert(1)</script> Museum Siginjai',
            ['Museum Siginjai' => 'museum-siginjai'],
        );

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<a href="/museum/museum-siginjai">Museum Siginjai</a>', $html);
    }

    #[Test]
    public function tanpa_tautan_teks_tetap_utuh_dan_baris_baru_dipertahankan(): void
    {
        $html = JawabanTautan::render("Baris satu.\nBaris dua.", []);

        $this->assertStringContainsString('<br />', $html);
        $this->assertStringContainsString('Baris satu.', $html);
        $this->assertStringContainsString('Baris dua.', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    #[Test]
    public function slug_tidak_aman_tidak_dijadikan_tautan(): void
    {
        $html = JawabanTautan::render(
            'Museum Jahat.',
            ['Museum Jahat.' => 'javascript:alert(1)'],
        );

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }
}
