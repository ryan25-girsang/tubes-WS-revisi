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

        $this->assertSame(4724, $pertama->countTriples());
        $this->assertSame($pertama->countTriples(), $kedua->countTriples());
        $this->assertSame($pertama->toRdfPhp(), $kedua->toRdfPhp());
        $this->assertSame($pertama->serialise('turtle'), $kedua->serialise('turtle'));
    }

    public function test_alias_provinsi_ditulis_sebagai_skos_alt_label(): void
    {
        $g = $this->satuMuseum()->build();
        $provinsi = 'https://museumsumatera.id/resource/province/aceh';

        $this->assertSame(
            ['Aceh'],
            array_map('strval', $g->all($provinsi, '<http://www.w3.org/2000/01/rdf-schema#label>')),
        );

        $alias = array_map('strval', $g->all($provinsi, '<http://www.w3.org/2004/02/skos/core#altLabel>'));

        $this->assertContains('NAD', $alias);
        $this->assertContains('Nanggroe Aceh Darussalam', $alias);
    }

    public function test_provinsi_tanpa_alias_tidak_menghasilkan_alt_label(): void
    {
        $g = $this->satuMuseum(['province' => 'Riau'])->build();
        $provinsi = 'https://museumsumatera.id/resource/province/riau';

        $this->assertCount(0, $g->all($provinsi, '<http://www.w3.org/2004/02/skos/core#altLabel>'));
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

    /**
     * Generator lama hanya menulis `sdp:name`, sehingga seluruh lapisan query yang
     * memakai `rdfs:label` (ChapterQueries, MuseumQueries, SearchFilter) mendapat
     * nol baris. Test ini mengunci dua-duanya: nama entitas harus terbaca lewat
     * `rdfs:label` **dan** `sdp:name`.
     */
    public function test_nama_entitas_terbaca_lewat_rdfs_label_dan_sdp_name(): void
    {
        $g = $this->satuMuseum(['themes' => ['etnografi'], 'era' => 'kolonial'])->build();

        $m = 'https://museumsumatera.id/resource/museum/museum-uji';
        $this->assertSame('Museum Uji', (string) $g->get($m, '<http://www.w3.org/2000/01/rdf-schema#label>'));
        $this->assertSame('Museum Uji', (string) $g->get($m, '<https://museumsumatera.id/ontology#name>'));

        $label = fn (string $iri): string => (string) $g->get($iri, '<http://www.w3.org/2000/01/rdf-schema#label>');

        $this->assertSame('Aceh', $label('https://museumsumatera.id/resource/province/aceh'));
        $this->assertSame('Banda Aceh', $label('https://museumsumatera.id/resource/city/banda-aceh'));
        $this->assertSame('Etnografi', $label('https://museumsumatera.id/resource/theme/etnografi'));
        $this->assertSame('Kolonial', $label('https://museumsumatera.id/resource/era/kolonial'));
        $this->assertSame(
            'Dari Pelabuhan ke Pedalaman',
            $label('https://museumsumatera.id/resource/chapter/1'),
        );
    }

    /**
     * Setiap museum di data asli harus punya `rdfs:label`. Bila satu saja hilang,
     * museum itu lenyap dari beranda, katalog, dan pencarian tanpa galat apa pun.
     */
    public function test_semua_museum_data_asli_punya_rdfs_label(): void
    {
        $g = $this->builder()->build();

        // `toRdfPhp()` memakai IRI tanpa kurung siku, sedangkan `get()`/`all()`
        // menerima bentuk ber-kurung. Dua bentuk itu sengaja dipisah di sini.
        $labelPhp = 'http://www.w3.org/2000/01/rdf-schema#label';
        $typePhp = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
        $label = '<'.$labelPhp.'>';
        $museumClass = 'https://museumsumatera.id/ontology#Museum';

        // Museum ditulis dengan tipe spesifik (StateMuseum/SiteMuseum/PrivateMuseum),
        // jadi yang dicari adalah subjek berlabel yang bertipe salah satu subkelas
        // itu — bukan `a sdp:Museum`, yang baru muncul setelah reasoner jalan.
        $museum = [];
        foreach ($g->toRdfPhp() as $subjek => $predikat) {
            if (! isset($predikat[$labelPhp])) {
                continue;
            }

            foreach ($predikat[$typePhp] ?? [] as $tipe) {
                $nilai = (string) ($tipe['value'] ?? '');

                if (str_starts_with($nilai, 'https://museumsumatera.id/ontology#')
                    && str_ends_with($nilai, 'Museum')
                    && $nilai !== $museumClass) {
                    $museum[] = $subjek;
                    break;
                }
            }
        }

        $this->assertCount(28, $museum);

        $tanpaLabel = [];
        foreach ($museum as $iri) {
            if ($g->get($iri, $label) === null) {
                $tanpaLabel[] = $iri;
            }
        }

        $this->assertSame([], $tanpaLabel, 'Museum tanpa rdfs:label akan hilang dari semua halaman.');
    }
}
