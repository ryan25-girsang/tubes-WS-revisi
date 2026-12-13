<?php

namespace Tests\Unit;

use App\Semantic\Queries\CatalogQueries;
use App\Semantic\Queries\PencarianGraf;
use App\Services\FusekiClient;
use Tests\TestCase;

class PencarianGrafTest extends TestCase
{
    public function test_kata_kunci_kosong_tidak_menghasilkan_filter(): void
    {
        $this->assertSame('', PencarianGraf::filter(null));
        $this->assertSame('', PencarianGraf::filter('   '));
    }

    public function test_kolom_museum_tetap_dicari(): void
    {
        $filter = PencarianGraf::filter('naskah');

        $this->assertStringContainsString('CONTAINS(LCASE(STR(?nama)), "naskah")', $filter);
        $this->assertStringContainsString('COALESCE(STR(?deskripsi), "")', $filter);
        $this->assertStringContainsString('CONTAINS(LCASE(COALESCE(STR(?alamat), "")), "naskah")', $filter);
        $this->assertStringContainsString('CONTAINS(LCASE(COALESCE(STR(?sejarah), "")), "naskah")', $filter);
    }

    public function test_setiap_jenis_node_punya_exists_sendiri(): void
    {
        $filter = PencarianGraf::filter('lonceng');

        foreach ([
            '?museum sdp:hasExhibit ?node',
            '?museum sdp:hasCollection ?node',
            '?museum sdp:hasFacility ?node',
            '?museum sdp:hasImage ?node',
            '?museum sdp:chapter ?node',
        ] as $jalur) {
            $this->assertStringContainsString('EXISTS { '.$jalur, $filter);
        }

        foreach (['sdp:exhibitTitle', 'sdp:exhibitMaterial', 'sdp:exhibitOrigin',
            'sdp:collectionCategory', 'sdp:facilityName',
            'sdp:imageTitle', 'sdp:imageCaption', 'sdp:chapterTitle'] as $properti) {
            $this->assertStringContainsString($properti, $filter);
        }
    }

    public function test_alias_provinsi_ikut_dicari(): void
    {
        $this->assertStringContainsString(
            '?museum sdp:locatedInProvince ?prov . ?prov skos:altLabel ?teks',
            PencarianGraf::filter('sumut'),
        );
    }

    public function test_kata_kunci_pendek_tidak_memakai_regex_toleran(): void
    {
        $this->assertStringNotContainsString('REGEX(', PencarianGraf::filter('ab'));
        $this->assertStringContainsString('REGEX(', PencarianGraf::filter('aceh'));
    }

    public function test_kata_kunci_berbahaya_dibersihkan(): void
    {
        $filter = PencarianGraf::filter('a"b OR 1=1 [x]+');

        $this->assertStringNotContainsString('a"b', $filter);
        $this->assertStringNotContainsString('[x]+', $filter);
        $this->assertStringNotContainsString(' OR 1=1', $filter);
    }

    public function test_filter_memakai_atau_antar_dimensi(): void
    {
        $filter = PencarianGraf::filter('lonceng');

        $this->assertStringStartsWith('FILTER(', $filter);
        $this->assertStringContainsString("\n  ||\n", $filter);
        $this->assertStringContainsString('EXISTS {', $filter);
    }

    public function test_batas_hasil_tetap_enam_puluh(): void
    {
        $q = (new CatalogQueries(
            new FusekiClient('http://fuseki.test/museum/query', 'http://fuseki.test/museum/update', 'http://fuseki.test/museum/data', 10),
        ))->catalogQuery(['q' => 'lonceng']);

        $this->assertStringContainsString('LIMIT 60', $q);
    }
}
