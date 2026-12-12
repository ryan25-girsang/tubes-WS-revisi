<?php

namespace Tests\Feature;

use EasyRdf\Graph;
use EasyRdf\RdfNamespace;
use Tests\TestCase;

class AsetDataTest extends TestCase
{
    public function test_berkas_aset_ada(): void
    {
        $this->assertFileExists(config('museum.paths.museums'));
        $this->assertFileExists(config('museum.paths.vocabularies'));
        $this->assertFileExists(config('museum.paths.ontology'));
    }

    public function test_data_memuat_28_museum(): void
    {
        $records = json_decode(file_get_contents(config('museum.paths.museums')), true);
        $this->assertCount(28, $records);
    }

    public function test_ontologi_bisa_diparse(): void
    {
        RdfNamespace::set('sdp', 'https://museumsumatera.id/ontology#');
        $g = new Graph();
        $g->parse(file_get_contents(config('museum.paths.ontology')), 'turtle');
        $this->assertGreaterThan(300, $g->countTriples());
    }

    public function test_ontologi_tidak_lagi_memberi_domain_museum_pada_image_url(): void
    {
        $ttl = file_get_contents(config('museum.paths.ontology'));
        $this->assertMatchesRegularExpression(
            '/sdp:imageUrl a owl:DatatypeProperty ;\s*rdfs:label "tautan gambar"@id ;\s*rdfs:range xsd:anyURI \./',
            $ttl
        );
    }

    public function test_setiap_foto_yang_dirujuk_ada_di_disk(): void
    {
        $records = json_decode(file_get_contents(config('museum.paths.museums')), true);
        $dirujuk = [];
        foreach ($records as $r) {
            if (!empty($r['imageUrl'])) {
                $dirujuk[] = $r['imageUrl'];
            }
            foreach ($r['gallery'] ?? [] as $foto) {
                if (!empty($foto['src'])) {
                    $dirujuk[] = $foto['src'];
                }
            }
        }
        $dirujuk = array_unique($dirujuk);
        $this->assertCount(75, $dirujuk);
        foreach ($dirujuk as $path) {
            $this->assertFileExists(public_path(ltrim($path, '/')), "Foto hilang: {$path}");
        }
    }

    public function test_kosakata_cocok_dengan_data(): void
    {
        $vocab = json_decode(file_get_contents(config('museum.paths.vocabularies')), true);
        $records = json_decode(file_get_contents(config('museum.paths.museums')), true);

        $this->assertCount(7, $vocab['chapters']);
        foreach ($records as $r) {
            $this->assertContains($r['province'], $vocab['provinces'], "Provinsi asing: {$r['province']}");
            $this->assertContains($r['era'], $vocab['eras'], "Era asing: {$r['era']}");
            $this->assertContains($r['chapter'], array_column($vocab['chapters'], 'index'));
            foreach ($r['themes'] as $tema) {
                $this->assertContains($tema, $vocab['themes'], "Tema asing: {$tema}");
            }
            foreach ($r['types'] ?? [] as $tipe) {
                $this->assertContains($tipe, $vocab['museumTypes'], "Tipe asing: {$tipe}");
            }
        }
    }
}
