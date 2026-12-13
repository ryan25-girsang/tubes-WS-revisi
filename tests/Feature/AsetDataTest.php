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
        $g = new Graph;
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

    public function test_domain_museum_pada_description_tetap_utuh(): void
    {
        $ttl = file_get_contents(config('museum.paths.ontology'));
        $this->assertMatchesRegularExpression(
            '/sdp:description a owl:DatatypeProperty ;\s*rdfs:label "deskripsi"@id ;\s*rdfs:domain sdp:Museum ;\s*rdfs:range xsd:string \./',
            $ttl
        );
    }

    public function test_setiap_foto_yang_dirujuk_ada_di_disk(): void
    {
        $records = json_decode(file_get_contents(config('museum.paths.museums')), true);
        $dirujuk = [];
        foreach ($records as $r) {
            if (! empty($r['imageUrl'])) {
                $dirujuk[] = $r['imageUrl'];
            }
            foreach ($r['gallery'] ?? [] as $foto) {
                if (! empty($foto['src'])) {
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
            $this->assertContains(
                $r['verificationStatus'],
                $vocab['verificationStatuses'],
                "Status verifikasi asing: {$r['verificationStatus']}"
            );
        }

        // Label harus lengkap untuk setiap nilai dan nilainya persis seperti di src/lib/types.ts proyek lama.
        $labelWajib = [
            'themeLabels' => [
                'themes' => [
                    'perjuangan' => 'Perjuangan',
                    'arkeologi' => 'Arkeologi',
                    'etnografi' => 'Etnografi',
                    'seni-budaya' => 'Seni & Budaya',
                    'sains-teknologi' => 'Sains & Teknologi',
                    'sejarah-alam' => 'Sejarah Alam',
                ],
            ],
            'eraLabels' => [
                'eras' => [
                    'pra-kolonial' => 'Pra-kolonial',
                    'kolonial' => 'Kolonial',
                    'kemerdekaan' => 'Kemerdekaan',
                    'modern' => 'Modern',
                ],
            ],
            'museumTypeLabels' => [
                'museumTypes' => [
                    'StateMuseum' => 'Museum Negeri',
                    'SiteMuseum' => 'Museum Situs',
                    'PrivateMuseum' => 'Museum Swasta',
                ],
            ],
        ];

        foreach ($labelWajib as $kunciLabel => $pasangan) {
            $kunciNilai = array_key_first($pasangan);
            $harapan = $pasangan[$kunciNilai];
            $labels = $vocab[$kunciLabel];

            $this->assertSame(
                array_keys($harapan),
                array_keys($labels),
                "Kunci {$kunciLabel} tidak lengkap atau berlebih"
            );

            foreach ($harapan as $nilai => $label) {
                $this->assertContains($nilai, $vocab[$kunciNilai], "Nilai {$nilai} hilang dari {$kunciNilai}");
                $this->assertNotEmpty($labels[$nilai] ?? '', "Label {$kunciLabel}.{$nilai} kosong");
                $this->assertSame($label, $labels[$nilai], "Label {$kunciLabel}.{$nilai} tidak sesuai");
            }
        }

        $this->assertSame(
            ['terverifikasi', 'perlu-verifikasi'],
            $vocab['verificationStatuses'],
            'Daftar verificationStatuses tidak sesuai'
        );
    }

    public function test_alias_provinsi_hanya_menyebut_provinsi_yang_ada(): void
    {
        $vocab = json_decode(file_get_contents(config('museum.paths.vocabularies')), true);

        $this->assertArrayHasKey('provinceAliases', $vocab);

        foreach ($vocab['provinceAliases'] as $provinsi => $alias) {
            $this->assertContains($provinsi, $vocab['provinces'], "Alias untuk provinsi asing: {$provinsi}");
            $this->assertNotEmpty($alias, "Alias provinsi {$provinsi} kosong");

            foreach ($alias as $satu) {
                $this->assertIsString($satu);
                $this->assertNotSame('', trim($satu), "Alias kosong pada {$provinsi}");
            }
        }
    }
}
