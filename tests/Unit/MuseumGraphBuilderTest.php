<?php

namespace Tests\Unit;

use App\Rdf\MuseumGraphBuilder;
use EasyRdf\Graph;
use PHPUnit\Framework\TestCase;

class MuseumGraphBuilderTest extends TestCase
{
    private function builder(): MuseumGraphBuilder
    {
        return MuseumGraphBuilder::fromFiles(
            __DIR__.'/../../data/museums.json',
            __DIR__.'/../../data/vocabularies.json',
        );
    }

    private function satuMuseum(array $override = []): MuseumGraphBuilder
    {
        $record = array_merge([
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
            'imageUrl' => '/images/museums/museum-uji/1.jpg',
            'officialUrl' => null,
            'admissionNote' => null,
            'chapter' => 1,
            'verificationStatus' => 'terverifikasi',
            'history' => ['Paragraf sejarah.'],
            'exhibits' => [],
            'gallery' => [],
            'sources' => [],
            'types' => ['StateMuseum'],
            'collections' => [],
            'facilities' => [],
            'collectionSize' => null,
        ], $override);

        $vocab = json_decode(file_get_contents(__DIR__.'/../../data/vocabularies.json'), true);
        $b = MuseumGraphBuilder::fromRecords([$record], $vocab);

        return $b;
    }

    public function test_tipe_spesifik_ditulis_tanpa_tipe_museum_umum(): void
    {
        $g = $this->satuMuseum()->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $tipe = array_map(fn ($r) => $r->getUri(), $g->all($m, '<http://www.w3.org/1999/02/22-rdf-syntax-ns#type>'));
        $this->assertContains('https://museumsumatera.id/ontology#StateMuseum', $tipe);
        $this->assertNotContains('https://museumsumatera.id/ontology#Museum', $tipe);
    }

    public function test_museum_dua_tipe_menulis_keduanya(): void
    {
        $g = $this->satuMuseum(['types' => ['SiteMuseum', 'StateMuseum']])->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $tipe = array_map(fn ($r) => $r->getUri(), $g->all($m, '<http://www.w3.org/1999/02/22-rdf-syntax-ns#type>'));
        $this->assertContains('https://museumsumatera.id/ontology#SiteMuseum', $tipe);
        $this->assertContains('https://museumsumatera.id/ontology#StateMuseum', $tipe);
    }

    public function test_literal_bertipe_benar(): void
    {
        $g = $this->satuMuseum()->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $tahun = $g->get($m, '<https://museumsumatera.id/ontology#establishedYear>');
        $this->assertSame('http://www.w3.org/2001/XMLSchema#gYear', $tahun->getDatatypeUri());
        $lat = $g->get($m, '<https://museumsumatera.id/ontology#latitude>');
        $this->assertSame('http://www.w3.org/2001/XMLSchema#decimal', $lat->getDatatypeUri());
        $url = $g->get($m, '<https://museumsumatera.id/ontology#imageUrl>');
        $this->assertSame('http://www.w3.org/2001/XMLSchema#anyURI', $url->getDatatypeUri());
        $nama = $g->get($m, '<https://museumsumatera.id/ontology#name>');
        $this->assertSame('id', $nama->getLang());
    }

    public function test_nilai_null_tidak_menghasilkan_triple(): void
    {
        $g = $this->satuMuseum(['officialUrl' => null, 'admissionNote' => null, 'collectionSize' => null])->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $this->assertNull($g->get($m, '<https://museumsumatera.id/ontology#officialUrl>'));
        $this->assertNull($g->get($m, '<https://museumsumatera.id/ontology#admissionNote>'));
        $this->assertNull($g->get($m, '<https://museumsumatera.id/ontology#collectionSize>'));
    }

    public function test_string_kosong_tidak_menghasilkan_triple(): void
    {
        $g = $this->satuMuseum(['description' => '   '])->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $this->assertNull($g->get($m, '<https://museumsumatera.id/ontology#description>'));
    }

    public function test_pameran_foto_sumber_dan_detail_terhubung(): void
    {
        $g = $this->satuMuseum([
            'exhibits' => [['title' => 'Keris', 'description' => 'Keris lama.', 'highlight' => true]],
            'gallery' => [[
                'src' => '/images/museums/museum-uji/1.jpg',
                'alt' => 'Foto', 'caption' => 'Keterangan', 'title' => 'Judul',
                'background' => 'Latar belakang foto yang cukup panjang.',
                'period' => '1915', 'credit' => 'Siapa', 'license' => 'CC BY',
                'licenseUrl' => 'https://license.example', 'sourceUrl' => 'https://source.example',
                'detail' => ['Poin satu', 'Poin dua'],
            ]],
            'sources' => [['label' => 'Sumber', 'url' => 'https://sumber.example']],
        ])->build();

        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $pameran = $g->get($m, '<https://museumsumatera.id/ontology#hasExhibit>');
        $this->assertSame('https://museumsumatera.id/resource/museum/museum-uji/exhibit/1', $pameran->getUri());
        $highlight = $g->get($pameran->getUri(), '<https://museumsumatera.id/ontology#exhibitHighlight>');
        $this->assertSame('http://www.w3.org/2001/XMLSchema#boolean', $highlight->getDatatypeUri());

        $foto = $g->get($m, '<https://museumsumatera.id/ontology#hasImage>');
        $this->assertSame('https://museumsumatera.id/resource/museum/museum-uji/image/1', $foto->getUri());
        $detail = $g->all($foto->getUri(), '<https://museumsumatera.id/ontology#imageDetail>');
        $this->assertCount(2, $detail);

        $sumber = $g->get($m, '<https://museumsumatera.id/ontology#hasSource>');
        $this->assertSame('https://museumsumatera.id/resource/museum/museum-uji/source/1', $sumber->getUri());
    }

    public function test_fasilitas_dan_relasi_museum_ditulis(): void
    {
        $vocab = json_decode(file_get_contents(__DIR__.'/../../data/vocabularies.json'), true);
        $a = [
            'slug' => 'museum-a', 'name' => 'Museum A', 'city' => 'Banda Aceh', 'province' => 'Aceh',
            'themes' => ['etnografi'], 'era' => 'kolonial', 'establishedYear' => 1915,
            'address' => 'Alamat', 'latitude' => 5.5, 'longitude' => 95.3,
            'description' => 'Deskripsi.', 'imageUrl' => null, 'officialUrl' => null,
            'admissionNote' => null, 'chapter' => 1, 'verificationStatus' => 'terverifikasi',
            'history' => [], 'exhibits' => [], 'gallery' => [], 'sources' => [],
            'types' => ['StateMuseum'], 'collections' => [], 'facilities' => ['perpustakaan'],
            'collectionSize' => null, 'relatedSlugs' => ['museum-b'],
        ];
        $b = array_merge($a, ['slug' => 'museum-b', 'name' => 'Museum B', 'facilities' => [], 'relatedSlugs' => ['museum-a']]);
        $g = MuseumGraphBuilder::fromRecords([$a, $b], $vocab)->build();

        $fa = $g->get('https://museumsumatera.id/resource/museum/museum-a', '<https://museumsumatera.id/ontology#hasFacility>');
        $this->assertSame('https://museumsumatera.id/resource/museum/museum-a/facility/1', $fa->getUri());
        $nama = $g->get($fa->getUri(), '<https://museumsumatera.id/ontology#facilityName>');
        $this->assertSame('perpustakaan', (string) $nama);

        $relasi = $g->all('https://museumsumatera.id/resource/museum/museum-a', '<https://museumsumatera.id/ontology#relatedMuseum>');
        $this->assertSame('https://museumsumatera.id/resource/museum/museum-b', $relasi[0]->getUri());
    }

    public function test_koleksi_memakai_iri_global(): void
    {
        $g = $this->satuMuseum(['collections' => ['etnografi', 'numismatika']])->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $koleksi = array_map(fn ($r) => $r->getUri(), $g->all($m, '<https://museumsumatera.id/ontology#hasCollection>'));
        $this->assertContains('https://museumsumatera.id/resource/collection/etnografi', $koleksi);
        $this->assertContains('https://museumsumatera.id/resource/collection/numismatika', $koleksi);
    }

    public function test_judul_bab_ditulis_dari_kosakata(): void
    {
        $g = $this->satuMuseum()->build();
        $bab = 'https://museumsumatera.id/resource/chapter/1';
        $judul = $g->get($bab, '<https://museumsumatera.id/ontology#chapterTitle>');
        $this->assertSame('Dari Pelabuhan ke Pedalaman', (string) $judul);
        $this->assertSame('1', (string) $g->get($bab, '<https://museumsumatera.id/ontology#chapterIndex>')->getValue());
    }

    public function test_teks_panjang_roundtrip_tidak_berubah(): void
    {
        $teks = "Kutip \"lurus\" dan \u{201C}lengkung\u{201D} juga pisah \u{2014} dan\nbaris baru\ttab.";
        $g = $this->satuMuseum(['description' => $teks])->build();
        $ttl = $g->serialise('turtle');
        $g2 = new Graph;
        $g2->parse($ttl, 'turtle');
        $balik = (string) $g2->get('https://museumsumatera.id/resource/museum/museum-uji', '<https://museumsumatera.id/ontology#description>');
        $this->assertSame($teks, $balik);
    }

    public function test_slug_duplikat_ditolak(): void
    {
        $vocab = json_decode(file_get_contents(__DIR__.'/../../data/vocabularies.json'), true);
        $r = [
            'slug' => 'sama', 'name' => 'A', 'city' => 'Banda Aceh', 'province' => 'Aceh',
            'themes' => ['etnografi'], 'era' => 'kolonial', 'establishedYear' => 1915,
            'address' => 'Alamat', 'latitude' => 5.5, 'longitude' => 95.3,
            'description' => 'Deskripsi.', 'imageUrl' => null, 'officialUrl' => null,
            'admissionNote' => null, 'chapter' => 1, 'verificationStatus' => 'terverifikasi',
            'history' => [], 'exhibits' => [], 'gallery' => [], 'sources' => [],
            'types' => ['StateMuseum'], 'collections' => [], 'facilities' => [], 'collectionSize' => null,
        ];
        $this->expectException(\InvalidArgumentException::class);
        MuseumGraphBuilder::fromRecords([$r, $r], $vocab)->build();
    }

    public function test_ringkasan_angka_benar_untuk_data_asli(): void
    {
        $s = $this->builder()->summary();
        $this->assertSame(28, $s['museum']);
        $this->assertSame(10, $s['provinsi']);
        $this->assertSame(6, $s['tema']);
        $this->assertSame(7, $s['bab']);
        $this->assertSame(114, $s['pameran']);
        $this->assertSame(75, $s['foto']);
        $this->assertSame(77, $s['sumber']);
        $this->assertSame(4, $s['fasilitas']);
        $this->assertGreaterThan(4000, $s['triple']);
    }

    public function test_hasil_roundtrip_data_asli_tidak_kehilangan_triple(): void
    {
        $g = $this->builder()->build();
        $awal = $g->countTriples();
        $ttl = $g->serialise('turtle');
        $g2 = new Graph;
        $g2->parse($ttl, 'turtle');
        $this->assertSame($awal, $g2->countTriples());
    }

    public function test_types_kosong_menulis_tipe_museum_umum(): void
    {
        $g = $this->satuMuseum(['types' => []])->build();
        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $tipe = array_map(fn ($r) => $r->getUri(), $g->all($m, '<http://www.w3.org/1999/02/22-rdf-syntax-ns#type>'));
        $this->assertSame(['https://museumsumatera.id/ontology#Museum'], $tipe);
    }

    public function test_founder_dan_heritage_menulis_triple_bila_terisi(): void
    {
        $g = $this->satuMuseum([
            'founder' => ['Pendiri Satu'],
            'heritage' => ['Cagar Budaya'],
        ])->build();

        $m = 'https://museumsumatera.id/resource/museum/museum-uji';

        $pendiri = $g->get($m, '<https://museumsumatera.id/ontology#hasFounder>');
        $this->assertSame($m.'/founder/1', $pendiri->getUri());
        $this->assertSame('Pendiri Satu', (string) $g->get($pendiri->getUri(), '<https://museumsumatera.id/ontology#personName>'));

        $warisan = 'https://museumsumatera.id/resource/museum/museum-uji/heritage/1';
        $this->assertSame('Cagar Budaya', (string) $g->get($warisan, '<https://museumsumatera.id/ontology#heritageLabel>'));
        $this->assertSame($m, $g->get($warisan, '<https://museumsumatera.id/ontology#isHeritageStatusOf>')->getUri());
    }

    public function test_ringkasan_memakai_graf_yang_diberikan(): void
    {
        $b = $this->builder();
        $g = $b->build();
        $s = $b->summary($g);
        $this->assertSame($g->countTriples(), $s['triple']);
        $this->assertSame(28, $s['museum']);
    }

    /**
     * `summary($graph)` harus menghitung graf yang diberikan, bukan membangun ulang
     * graf dari record. Graf yang sengaja berbeda (kosong dan satu triple buatan)
     * membuat implementasi yang memanggil `$this->build()` di dalam `summary()` gagal.
     */
    public function test_ringkasan_tidak_membangun_ulang_graf(): void
    {
        $b = $this->builder();

        $kosong = new Graph;
        $this->assertSame(0, $kosong->countTriples());
        $this->assertSame(0, $b->summary($kosong)['triple']);

        $satu = new Graph;
        $satu->addResource(
            'https://museumsumatera.id/resource/museum/museum-uji',
            '<https://museumsumatera.id/ontology#relatedMuseum>',
            'https://museumsumatera.id/resource/museum/museum-lain',
        );
        $this->assertSame(1, $satu->countTriples());
        $this->assertSame(1, $b->summary($satu)['triple']);

        // Angka non-triple tetap dihitung dari record, bukan dari graf.
        $this->assertSame(28, $b->summary($kosong)['museum']);
    }

    /**
     * `$ditulis` adalah state antar-node di dalam satu build. Bila tidak direset di awal
     * `build()`, build kedua pada instance yang sama melewatkan node bersama
     * (provinsi, kota, tema, era, bab, koleksi) sehingga grafnya menyusut.
     */
    public function test_build_dua_kali_pada_instance_sama_menghasilkan_graf_identik(): void
    {
        $b = $this->builder();

        $pertama = $b->build();
        $kedua = $b->build();

        $this->assertSame(4362, $pertama->countTriples());
        $this->assertSame($pertama->countTriples(), $kedua->countTriples());
        $this->assertSame($pertama->toRdfPhp(), $kedua->toRdfPhp());
        $this->assertSame($pertama->serialise('turtle'), $kedua->serialise('turtle'));
    }

    public function test_from_files_berkas_tidak_ada_melempar_runtime_exception(): void
    {
        $vocab = __DIR__.'/../../data/vocabularies.json';
        $hilang = sys_get_temp_dir().'/museum-tidak-ada-'.uniqid().'.json';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($hilang);

        MuseumGraphBuilder::fromFiles($hilang, $vocab);
    }

    public function test_from_files_json_tidak_valid_melempar_runtime_exception_dengan_sebab(): void
    {
        $vocab = __DIR__.'/../../data/vocabularies.json';
        $rusak = tempnam(sys_get_temp_dir(), 'museum-rusak-');
        $isiRusak = '{"museums": ';
        file_put_contents($rusak, $isiRusak);

        // Sebab yang diharapkan, dibaca dari state json_decode yang sama.
        json_decode($isiRusak, true);
        $sebab = json_last_error_msg();
        $this->assertNotSame('No error', $sebab);

        try {
            MuseumGraphBuilder::fromFiles($rusak, $vocab);
            $this->fail('JSON rusak seharusnya melempar RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('JSON tidak valid', $e->getMessage());
            $this->assertStringContainsString($rusak, $e->getMessage());
            $this->assertStringContainsString($sebab, $e->getMessage());
        } finally {
            @unlink($rusak);
        }
    }

    public function test_slug_kosong_ditolak(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/slug/');
        $this->satuMuseum(['province' => '東京'])->build();
    }

    public function test_record_bukan_array_ditolak(): void
    {
        $vocab = json_decode(file_get_contents(__DIR__.'/../../data/vocabularies.json'), true);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('indeks 1');

        MuseumGraphBuilder::fromRecords([
            ['slug' => 'museum-a', 'name' => 'Museum A'],
            'bukan-array',
        ], $vocab);
    }
}
