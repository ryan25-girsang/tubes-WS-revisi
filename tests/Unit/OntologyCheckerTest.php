<?php

namespace Tests\Unit;

use App\Rdf\MuseumGraphBuilder;
use App\Rdf\OntologyChecker;
use EasyRdf\Graph;
use PHPUnit\Framework\TestCase;

class OntologyCheckerTest extends TestCase
{
    private const SDP = 'https://museumsumatera.id/ontology#';

    private function onto(string $ttl): Graph
    {
        $g = new Graph;
        $g->parse($ttl, 'turtle');

        return $g;
    }

    private function data(string $ttl): Graph
    {
        $g = new Graph;
        $g->parse($ttl, 'turtle');

        return $g;
    }

    public function test_ontologi_sehat_tidak_menghasilkan_temuan(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            @prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .
            sdp:Museum a owl:Class .
            sdp:StateMuseum a owl:Class ; rdfs:subClassOf sdp:Museum .
            sdp:locatedInProvince a owl:ObjectProperty ; rdfs:domain sdp:Museum ; rdfs:range sdp:Province .
            sdp:Province a owl:Class .
        ');
        $data = $this->data('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            <https://museumsumatera.id/resource/museum/a> a sdp:StateMuseum ; sdp:locatedInProvince <https://museumsumatera.id/resource/province/aceh> .
            <https://museumsumatera.id/resource/province/aceh> a sdp:Province .
        ');
        $this->assertCount(0, (new OntologyChecker)->check($onto, $data));
    }

    public function test_properti_objek_tanpa_domain_dan_range_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:Museum a owl:Class .
            sdp:hasTheme a owl:ObjectProperty .
        ');
        $temuan = (new OntologyChecker)->check($onto, $this->data(''));
        $this->assertNotEmpty($temuan);
        $this->assertStringContainsString('hasTheme', implode(' ', array_map('strval', $temuan)));
    }

    public function test_properti_ber_inverse_dikecualikan(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:Museum a owl:Class .
            sdp:hasImage a owl:ObjectProperty ; owl:inverseOf sdp:imageOfMuseum .
            sdp:imageOfMuseum a owl:ObjectProperty ; owl:inverseOf sdp:hasImage .
        ');
        $temuan = (new OntologyChecker)->check($onto, $this->data(''));
        $this->assertCount(0, $temuan);
    }

    public function test_properti_bermakna_ganda_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:Museum a owl:Class .
            sdp:aneh a owl:ObjectProperty, owl:DatatypeProperty .
        ');
        $temuan = (new OntologyChecker)->check($onto, $this->data(''));
        $this->assertNotEmpty($temuan);
        $this->assertStringContainsString('aneh', implode(' ', array_map('strval', $temuan)));
    }

    public function test_kelas_dipakai_tapi_tidak_dideklarasikan_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:Museum a owl:Class .
        ');
        $data = $this->data('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            <https://museumsumatera.id/resource/museum/a> a sdp:Museum, sdp:KelasAsing .
        ');
        $temuan = (new OntologyChecker)->check($onto, $data);
        $this->assertStringContainsString('KelasAsing', implode(' ', array_map('strval', $temuan)));
    }

    public function test_properti_dipakai_tapi_tidak_dideklarasikan_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            sdp:Museum a owl:Class .
        ');
        $data = $this->data('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            <https://museumsumatera.id/resource/museum/a> a sdp:Museum ; sdp:propertiAsing "x" .
        ');
        $temuan = (new OntologyChecker)->check($onto, $data);
        $this->assertStringContainsString('propertiAsing', implode(' ', array_map('strval', $temuan)));
    }

    public function test_individu_dua_kelas_disjoint_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            @prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .
            sdp:Museum a owl:Class .
            sdp:StateMuseum a owl:Class ; rdfs:subClassOf sdp:Museum ; owl:disjointWith sdp:PrivateMuseum .
            sdp:PrivateMuseum a owl:Class ; rdfs:subClassOf sdp:Museum .
        ');
        $data = $this->data('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            <https://museumsumatera.id/resource/museum/a> a sdp:StateMuseum, sdp:PrivateMuseum .
        ');
        $temuan = (new OntologyChecker)->check($onto, $data);
        $this->assertStringContainsString('disjoint', strtolower(implode(' ', array_map('strval', $temuan))));
    }

    public function test_subkelas_museum_tanpa_individu_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            @prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .
            sdp:Museum a owl:Class .
            sdp:StateMuseum a owl:Class ; rdfs:subClassOf sdp:Museum .
            sdp:SiteMuseum a owl:Class ; rdfs:subClassOf sdp:Museum .
        ');
        $data = $this->data('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            <https://museumsumatera.id/resource/museum/a> a sdp:StateMuseum .
        ');
        $temuan = (new OntologyChecker)->check($onto, $data);
        $this->assertStringContainsString('SiteMuseum', implode(' ', array_map('strval', $temuan)));
    }

    public function test_pelanggaran_domain_terdeteksi(): void
    {
        $onto = $this->onto('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix owl: <http://www.w3.org/2002/07/owl#> .
            @prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .
            @prefix xsd: <http://www.w3.org/2001/XMLSchema#> .
            sdp:Museum a owl:Class .
            sdp:Image a owl:Class .
            sdp:imageUrl a owl:DatatypeProperty ; rdfs:domain sdp:Museum ; rdfs:range xsd:anyURI .
        ');
        $data = $this->data('
            @prefix sdp: <https://museumsumatera.id/ontology#> .
            @prefix res: <https://museumsumatera.id/resource/> .
            <https://museumsumatera.id/resource/museum/a/image/1> a sdp:Image ; sdp:imageUrl "/x.jpg" .
        ');
        $temuan = (new OntologyChecker)->check($onto, $data);
        $this->assertStringContainsString('imageUrl', implode(' ', array_map('strval', $temuan)));
    }

    public function test_ontologi_dan_data_asli_lolos_semua_aturan(): void
    {
        $onto = new Graph;
        $onto->parse(file_get_contents(__DIR__.'/../../ontology/museum-sumatera.ttl'), 'turtle');
        $data = MuseumGraphBuilder::fromFiles(
            __DIR__.'/../../data/museums.json',
            __DIR__.'/../../data/vocabularies.json',
        )->build();

        $temuan = (new OntologyChecker)->check($onto, $data);
        $this->assertCount(0, $temuan, implode("\n", array_map('strval', $temuan)));
    }
}
