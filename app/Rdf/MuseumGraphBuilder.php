<?php

namespace App\Rdf;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\RdfNamespace;
use InvalidArgumentException;
use RuntimeException;

/**
 * Menyusun graf RDF museum Sumatera dari `data/museums.json` + `data/vocabularies.json`.
 *
 * Graf yang dihasilkan hanya berisi data — tidak ada blok aksioma ontologi. Aksioma
 * tinggal di `ontology/museum-sumatera.ttl` dan diunggah terpisah ke Fuseki.
 *
 * Aturan yang dipegang (lihat docs/superpowers/specs/…-design.md §7.3):
 * - Tipe museum ditulis spesifik saja (`StateMuseum`/`SiteMuseum`/`PrivateMuseum`);
 *   `sdp:Museum` hanya ditulis bila `types[]` kosong.
 * - Nilai `null` atau string kosong (termasuk yang hanya berisi spasi) tidak
 *   menghasilkan triple sama sekali.
 * - Koleksi memakai IRI global `res:collection/{kategori}` karena kategori adalah
 *   klasifikasi, bukan benda milik satu museum.
 */
final class MuseumGraphBuilder
{
    public const SDP = 'https://museumsumatera.id/ontology#';

    public const RES = 'https://museumsumatera.id/resource/';

    public const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

    public const RDFS_LABEL = 'http://www.w3.org/2000/01/rdf-schema#label';

    public const SKOS_ALT_LABEL = 'http://www.w3.org/2004/02/skos/core#altLabel';

    private const XSD_GYEAR = 'xsd:gYear';

    private const XSD_DECIMAL = 'xsd:decimal';

    private const XSD_INTEGER = 'xsd:integer';

    private const XSD_ANYURI = 'xsd:anyURI';

    private const XSD_BOOLEAN = 'xsd:boolean';

    /** @var array<int, array<string, mixed>> */
    private array $records;

    /** @var array<string, mixed> */
    private array $vocab;

    /**
     * IRI yang sudah ditulis sekali (provinsi, kota, tema, era, bab, koleksi).
     *
     * @var array<string, bool>
     */
    private array $ditulis = [];

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<string, mixed>  $vocab
     */
    private function __construct(array $records, array $vocab)
    {
        $this->records = self::pastikanRecordArray($records);
        $this->vocab = $vocab;
    }

    /**
     * Record yang bukan array ditolak, bukan dibuang diam-diam: membuangnya membuat
     * `summary()['museum']` berbeda dari isi graf tanpa peringatan apa pun.
     *
     * @param  array<int|string, mixed>  $records
     * @return array<int, array<string, mixed>>
     */
    private static function pastikanRecordArray(array $records): array
    {
        $bersih = [];

        foreach ($records as $index => $record) {
            if (! is_array($record)) {
                throw new InvalidArgumentException(
                    "Record museum pada indeks {$index} bukan array; periksa berkas data museum"
                );
            }

            $bersih[] = $record;
        }

        return $bersih;
    }

    public static function fromFiles(string $museumsPath, string $vocabPath): self
    {
        return self::fromRecords(self::bacaJson($museumsPath), self::bacaJson($vocabPath));
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<string, mixed>  $vocab
     */
    public static function fromRecords(array $records, array $vocab): self
    {
        return new self($records, $vocab);
    }

    public function build(): Graph
    {
        // Reset paling awal: validasi di bawah boleh gagal, dan state tidak boleh
        // tertinggal dari build sebelumnya.
        $this->ditulis = [];

        RdfNamespace::set('sdp', self::SDP);
        RdfNamespace::set('res', self::RES);

        $this->pastikanSlugUnik();

        $graph = new Graph;

        foreach ($this->records as $record) {
            $this->tulisMuseum($graph, $record);
        }

        $this->tulisRelasi($graph);

        return $graph;
    }

    /**
     * Ringkasan isi graf. Bila `$graph` diberikan, graf itu yang dihitung sehingga
     * pemanggil tidak perlu membangun graf dua kali; bila tidak, graf dibangun sekali.
     *
     * @return array{museum: int, provinsi: int, tema: int, bab: int, pameran: int, foto: int, sumber: int, fasilitas: int, triple: int}
     */
    public function summary(?Graph $graph = null): array
    {
        $provinsi = [];
        $tema = [];
        $bab = [];
        $pameran = 0;
        $foto = 0;
        $sumber = 0;
        $fasilitas = 0;

        foreach ($this->records as $record) {
            $namaProvinsi = $this->teksBersih($record['province'] ?? null);
            if ($namaProvinsi !== '') {
                $provinsi[$this->slug($namaProvinsi)] = true;
            }

            foreach ($this->daftar($record['themes'] ?? null) as $theme) {
                $isi = $this->teksBersih($theme);
                if ($isi !== '') {
                    $tema[$this->slug($isi)] = true;
                }
            }

            $nomorBab = $this->nomorBab($record['chapter'] ?? null);
            if ($nomorBab !== null) {
                $bab[$nomorBab] = true;
            }

            $pameran += count($this->daftar($record['exhibits'] ?? null));
            $foto += count($this->daftar($record['gallery'] ?? null));
            $sumber += count($this->daftar($record['sources'] ?? null));
            $fasilitas += count($this->daftar($record['facilities'] ?? null));
        }

        return [
            'museum' => count($this->records),
            'provinsi' => count($provinsi),
            'tema' => count($tema),
            'bab' => count($bab),
            'pameran' => $pameran,
            'foto' => $foto,
            'sumber' => $sumber,
            'fasilitas' => $fasilitas,
            'triple' => ($graph ?? $this->build())->countTriples(),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function tulisMuseum(Graph $graph, array $record): void
    {
        $slug = $this->teksBersih($record['slug'] ?? null);
        $museum = self::RES.'museum/'.$slug;

        $this->tulisTipeMuseum($graph, $museum, $record);

        $this->tambahNama($graph, $museum, $this->literalTeks($record['name'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'description', $this->literalTeks($record['description'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'address', $this->literalTeks($record['address'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'admissionNote', $this->literalTeks($record['admissionNote'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'governingBody', $this->literalTeks($record['governingBody'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'openingHours', $this->literalTeks($record['openingHours'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'verificationStatus', $this->literalTeks($record['verificationStatus'] ?? null));
        $this->tambahLiteral($graph, $museum, self::SDP.'establishedYear', $this->literalBertipe($record['establishedYear'] ?? null, self::XSD_GYEAR));
        $this->tambahLiteral($graph, $museum, self::SDP.'latitude', $this->literalBertipe($record['latitude'] ?? null, self::XSD_DECIMAL));
        $this->tambahLiteral($graph, $museum, self::SDP.'longitude', $this->literalBertipe($record['longitude'] ?? null, self::XSD_DECIMAL));
        $this->tambahLiteral($graph, $museum, self::SDP.'collectionSize', $this->literalBertipe($record['collectionSize'] ?? null, self::XSD_INTEGER));
        $this->tambahLiteral($graph, $museum, self::SDP.'imageUrl', $this->literalBertipe($record['imageUrl'] ?? null, self::XSD_ANYURI));
        $this->tambahLiteral($graph, $museum, self::SDP.'officialUrl', $this->literalBertipe($record['officialUrl'] ?? null, self::XSD_ANYURI));

        foreach ($this->daftar($record['history'] ?? null) as $paragraf) {
            $this->tambahLiteral($graph, $museum, self::SDP.'history', $this->literalTeks($paragraf));
        }

        $this->tulisLokasi($graph, $museum, $record);
        $this->tulisTemaDanEra($graph, $museum, $record);

        $bab = $this->tulisBab($graph, $record['chapter'] ?? null);
        if ($bab !== null) {
            $graph->addResource($museum, self::SDP.'chapter', $bab);
        }

        foreach ($this->daftar($record['collections'] ?? null) as $kategori) {
            $koleksi = $this->tulisKoleksi($graph, $kategori);
            if ($koleksi !== null) {
                $graph->addResource($museum, self::SDP.'hasCollection', $koleksi);
            }
        }

        foreach ($this->daftar($record['exhibits'] ?? null) as $index => $pameran) {
            $this->tulisPameran($graph, $museum, $index, $pameran);
        }

        foreach ($this->daftar($record['gallery'] ?? null) as $index => $foto) {
            $this->tulisFoto($graph, $museum, $index, $foto);
        }

        foreach ($this->daftar($record['sources'] ?? null) as $index => $sumber) {
            $this->tulisSumber($graph, $museum, $index, $sumber);
        }

        foreach ($this->daftar($record['facilities'] ?? null) as $index => $fasilitas) {
            $this->tulisFasilitas($graph, $museum, $index, $fasilitas);
        }

        foreach ($this->daftar($record['founder'] ?? null) as $index => $pendiri) {
            $this->tulisPendiri($graph, $museum, $index, $pendiri);
        }

        foreach ($this->daftar($record['heritage'] ?? null) as $index => $warisan) {
            $this->tulisHeritage($graph, $museum, $index, $warisan);
        }
    }

    /**
     * Tipe ditulis spesifik saja. `sdp:Museum` hanya jaring pengaman bila `types[]` kosong.
     *
     * @param  array<string, mixed>  $record
     */
    private function tulisTipeMuseum(Graph $graph, string $museum, array $record): void
    {
        $tipe = [];

        foreach ($this->daftar($record['types'] ?? null) as $jenis) {
            $isi = $this->teksBersih($jenis);
            if ($isi !== '') {
                $tipe[$isi] = true;
            }
        }

        if ($tipe === []) {
            $tipe['Museum'] = true;
        }

        foreach (array_keys($tipe) as $jenis) {
            $graph->addResource($museum, self::RDF_TYPE, self::SDP.$jenis);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function tulisLokasi(Graph $graph, string $museum, array $record): void
    {
        $provinsi = $this->tulisProvinsi($graph, $record['province'] ?? null);
        if ($provinsi !== null) {
            $graph->addResource($museum, self::SDP.'locatedInProvince', $provinsi);
        }

        $kota = $this->tulisKota($graph, $record['city'] ?? null, $provinsi);
        if ($kota !== null) {
            $graph->addResource($museum, self::SDP.'locatedInCity', $kota);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function tulisTemaDanEra(Graph $graph, string $museum, array $record): void
    {
        foreach ($this->daftar($record['themes'] ?? null) as $theme) {
            $tema = $this->tulisTema($graph, $theme);
            if ($tema !== null) {
                $graph->addResource($museum, self::SDP.'hasTheme', $tema);
            }
        }

        $era = $this->tulisEra($graph, $record['era'] ?? null);
        if ($era !== null) {
            $graph->addResource($museum, self::SDP.'hasEra', $era);
        }
    }

    private function tulisProvinsi(Graph $graph, mixed $province): ?string
    {
        $nama = $this->teksBersih($province);
        if ($nama === '') {
            return null;
        }

        $iri = self::RES.'province/'.$this->slug($nama);
        if (isset($this->ditulis[$iri])) {
            return $iri;
        }

        $this->ditulis[$iri] = true;
        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Province');
        $this->tambahNama($graph, $iri, Literal::create($nama, 'id'));

        foreach ($this->daftar($this->vocab['provinceAliases'][$nama] ?? null) as $alias) {
            $this->tambahLiteral($graph, $iri, self::SKOS_ALT_LABEL, $this->literalTeks($alias));
        }

        return $iri;
    }

    private function tulisKota(Graph $graph, mixed $city, ?string $provinsi): ?string
    {
        $nama = $this->teksBersih($city);
        if ($nama === '') {
            return null;
        }

        $iri = self::RES.'city/'.$this->slug($nama);
        if (isset($this->ditulis[$iri])) {
            return $iri;
        }

        $this->ditulis[$iri] = true;
        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'City');
        $this->tambahNama($graph, $iri, Literal::create($nama, 'id'));

        if ($provinsi !== null) {
            $graph->addResource($iri, self::SDP.'partOfProvince', $provinsi);
        }

        return $iri;
    }

    private function tulisTema(Graph $graph, mixed $theme): ?string
    {
        $kunci = $this->teksBersih($theme);
        if ($kunci === '') {
            return null;
        }

        $iri = self::RES.'theme/'.$this->slug($kunci);
        if (isset($this->ditulis[$iri])) {
            return $iri;
        }

        $this->ditulis[$iri] = true;
        $label = $this->teksBersih($this->vocab['themeLabels'][$kunci] ?? null);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Theme');
        $this->tambahNama($graph, $iri, Literal::create($label === '' ? $kunci : $label, 'id'));

        return $iri;
    }

    private function tulisEra(Graph $graph, mixed $era): ?string
    {
        $kunci = $this->teksBersih($era);
        if ($kunci === '') {
            return null;
        }

        $iri = self::RES.'era/'.$this->slug($kunci);
        if (isset($this->ditulis[$iri])) {
            return $iri;
        }

        $this->ditulis[$iri] = true;
        $label = $this->teksBersih($this->vocab['eraLabels'][$kunci] ?? null);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Era');
        $this->tambahNama($graph, $iri, Literal::create($label === '' ? $kunci : $label, 'id'));

        return $iri;
    }

    private function tulisBab(Graph $graph, mixed $chapter): ?string
    {
        $nomor = $this->nomorBab($chapter);
        if ($nomor === null) {
            return null;
        }

        $iri = self::RES.'chapter/'.$nomor;
        if (isset($this->ditulis[$iri])) {
            return $iri;
        }

        $this->ditulis[$iri] = true;
        $bab = $this->babDariKosakata($nomor);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Chapter');
        $graph->addLiteral($iri, self::SDP.'chapterIndex', Literal::create($nomor, null, self::XSD_INTEGER));

        $judul = $this->literalTeks($bab['title'] ?? null);
        if ($judul !== null) {
            $graph->addLiteral($iri, self::SDP.'chapterTitle', $judul);
            // Label bab memakai judulnya ("Dari Pelabuhan ke Pedalaman"), bukan
            // "Bab I": label yang tampil di halaman harus terbaca, sedangkan
            // nomor bab sudah punya `sdp:chapterIndex` dan `sdp:name` "Bab I".
            $this->tambahLiteral($graph, $iri, self::RDFS_LABEL, $judul);
        }

        $label = $this->literalTeks($bab['label'] ?? null);
        if ($label !== null) {
            // `sdp:name` sengaja tetap "Bab I" (nama pendek dari kosakata), dan
            // `rdfs:label` di atas memakai judul bab. Kueri yang memakai salah
            // satunya tetap mendapat sesuatu yang masuk akal untuk ditampilkan.
            $graph->addLiteral($iri, self::SDP.'name', $label);
        }

        return $iri;
    }

    private function tulisKoleksi(Graph $graph, mixed $kategori): ?string
    {
        $isi = $this->teksBersih($kategori);
        if ($isi === '') {
            return null;
        }

        // IRI global: kategori adalah klasifikasi, bukan benda milik satu museum.
        $iri = self::RES.'collection/'.$this->slug($isi);
        if (isset($this->ditulis[$iri])) {
            return $iri;
        }

        $this->ditulis[$iri] = true;

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Collection');
        $this->tambahNama($graph, $iri, Literal::create($isi, 'id'));
        $graph->addLiteral($iri, self::SDP.'collectionCategory', Literal::create($isi, 'id'));

        return $iri;
    }

    private function tulisPameran(Graph $graph, string $museum, int $index, mixed $pameran): void
    {
        if (! is_array($pameran)) {
            return;
        }

        $iri = $museum.'/exhibit/'.($index + 1);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Exhibit');
        $graph->addResource($museum, self::SDP.'hasExhibit', $iri);
        $graph->addLiteral($iri, self::SDP.'exhibitIndex', Literal::create($index + 1, null, self::XSD_INTEGER));

        $judul = $this->literalTeks($pameran['title'] ?? null);
        $this->tambahNama($graph, $iri, $judul);
        $this->tambahLiteral($graph, $iri, self::SDP.'exhibitTitle', $judul);
        $this->tambahLiteral($graph, $iri, self::SDP.'exhibitDescription', $this->literalTeks($pameran['description'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'exhibitPeriod', $this->literalTeks($pameran['period'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'exhibitOrigin', $this->literalTeks($pameran['origin'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'exhibitMaterial', $this->literalTeks($pameran['material'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'exhibitHighlight', $this->literalBertipe($pameran['highlight'] ?? null, self::XSD_BOOLEAN));
    }

    private function tulisFoto(Graph $graph, string $museum, int $index, mixed $foto): void
    {
        if (! is_array($foto)) {
            return;
        }

        $iri = $museum.'/image/'.($index + 1);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Image');
        $graph->addResource($museum, self::SDP.'hasImage', $iri);
        $graph->addLiteral($iri, self::SDP.'imageIndex', Literal::create($index + 1, null, self::XSD_INTEGER));

        $judul = $this->literalTeks($foto['title'] ?? null) ?? $this->literalTeks($foto['caption'] ?? null) ?? $this->literalTeks($foto['alt'] ?? null);
        $this->tambahNama($graph, $iri, $judul);
        $this->tambahLiteral($graph, $iri, self::SDP.'imageTitle', $this->literalTeks($foto['title'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageAlt', $this->literalTeks($foto['alt'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageCaption', $this->literalTeks($foto['caption'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageBackground', $this->literalTeks($foto['background'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imagePeriod', $this->literalTeks($foto['period'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageCredit', $this->literalTeks($foto['credit'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageLicense', $this->literalTeks($foto['license'] ?? null));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageLicenseUrl', $this->literalBertipe($foto['licenseUrl'] ?? null, self::XSD_ANYURI));
        $this->tambahLiteral($graph, $iri, self::SDP.'imageSource', $this->literalBertipe($foto['sourceUrl'] ?? null, self::XSD_ANYURI));
        // Museum dan node foto sama-sama menulis `sdp:imageUrl`; keduanya sengaja dipertahankan.
        $this->tambahLiteral($graph, $iri, self::SDP.'imageUrl', $this->literalBertipe($foto['src'] ?? null, self::XSD_ANYURI));

        $nomor = 0;
        foreach ($this->daftar($foto['detail'] ?? null) as $poin) {
            $teks = $this->literalTeks($poin);
            if ($teks === null) {
                continue;
            }

            $nomor++;
            $detail = $iri.'/detail/'.$nomor;

            $graph->addResource($detail, self::RDF_TYPE, self::SDP.'ImageDetail');
            $graph->addResource($iri, self::SDP.'imageDetail', $detail);
            $graph->addLiteral($detail, self::SDP.'detailIndex', Literal::create($nomor, null, self::XSD_INTEGER));
            $graph->addLiteral($detail, self::SDP.'detailText', $teks);
        }
    }

    private function tulisSumber(Graph $graph, string $museum, int $index, mixed $sumber): void
    {
        if (! is_array($sumber)) {
            return;
        }

        $iri = $museum.'/source/'.($index + 1);
        $label = $this->literalTeks($sumber['label'] ?? null);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Source');
        $graph->addResource($museum, self::SDP.'hasSource', $iri);
        $graph->addLiteral($iri, self::SDP.'sourceIndex', Literal::create($index + 1, null, self::XSD_INTEGER));
        $this->tambahNama($graph, $iri, $label);
        $this->tambahLiteral($graph, $iri, self::SDP.'sourceLabel', $label);
        $this->tambahLiteral($graph, $iri, self::SDP.'sourceUrl', $this->literalBertipe($sumber['url'] ?? null, self::XSD_ANYURI));
    }

    private function tulisFasilitas(Graph $graph, string $museum, int $index, mixed $fasilitas): void
    {
        $nama = $this->literalTeks($fasilitas);
        if ($nama === null) {
            return;
        }

        $iri = $museum.'/facility/'.($index + 1);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Facility');
        $graph->addResource($museum, self::SDP.'hasFacility', $iri);
        $this->tambahNama($graph, $iri, $nama);
        $graph->addLiteral($iri, self::SDP.'facilityName', $nama);
    }

    /**
     * `founder` tidak ada di data hari ini; ditangani bila kelak terisi.
     */
    private function tulisPendiri(Graph $graph, string $museum, int $index, mixed $pendiri): void
    {
        $nama = $this->literalTeks($pendiri);
        if ($nama === null) {
            return;
        }

        $iri = $museum.'/founder/'.($index + 1);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'Founder');
        $graph->addResource($museum, self::SDP.'hasFounder', $iri);
        $this->tambahNama($graph, $iri, $nama);
        $graph->addLiteral($iri, self::SDP.'personName', $nama);
    }

    /**
     * `heritage` tidak ada di data hari ini; ditangani bila kelak terisi.
     */
    private function tulisHeritage(Graph $graph, string $museum, int $index, mixed $warisan): void
    {
        $label = $this->literalTeks($warisan);
        if ($label === null) {
            return;
        }

        $iri = $museum.'/heritage/'.($index + 1);

        $graph->addResource($iri, self::RDF_TYPE, self::SDP.'HeritageStatus');
        $this->tambahNama($graph, $iri, $label);
        $graph->addLiteral($iri, self::SDP.'heritageLabel', $label);
        $graph->addResource($iri, self::SDP.'isHeritageStatusOf', $museum);
    }

    /**
     * `relatedSlugs` ditulis dua arah supaya data satu arah tidak menghasilkan graf asimetris.
     */
    private function tulisRelasi(Graph $graph): void
    {
        foreach ($this->records as $record) {
            $slug = $this->teksBersih($record['slug'] ?? null);
            if ($slug === '') {
                continue;
            }

            $dari = self::RES.'museum/'.$slug;

            foreach ($this->daftar($record['relatedSlugs'] ?? null) as $target) {
                $keSlug = $this->teksBersih($target);
                if ($keSlug === '') {
                    continue;
                }

                $ke = self::RES.'museum/'.$keSlug;
                $graph->addResource($dari, self::SDP.'relatedMuseum', $ke);
                $graph->addResource($ke, self::SDP.'relatedMuseum', $dari);
            }
        }
    }

    private function tambahLiteral(Graph $graph, string $subjek, string $properti, ?Literal $nilai): void
    {
        if ($nilai === null) {
            return;
        }

        $graph->addLiteral($subjek, $properti, $nilai);
    }

    /**
     * Nama manusiawi sebuah entitas: ditulis sebagai `rdfs:label` **dan** `sdp:name`.
     *
     * Dua-duanya wajib. `rdfs:label` adalah properti standar RDF yang dibaca seluruh
     * lapisan query (`ChapterQueries`, `MuseumQueries`, `SearchFilter`), sedangkan
     * `sdp:name` adalah nama yang dipakai generator lama dan masih dirujuk ontologi
     * (`sdp:name` punya `rdfs:range xsd:string` tanpa domain). Menulis keduanya
     * membuat kueri lama dan baru sama-sama jalan, dan museum tidak lagi hilang
     * diam-diam dari hasil ketika ada yang memakai `rdfs:label`.
     *
     * Sebelum ini generator hanya menulis `sdp:name`, sehingga
     * `?museum a sdp:Museum . ?museum rdfs:label ?nama` mengembalikan 0 dari 28
     * museum — dan itu membuat beranda, halaman museum, serta pencarian kosong.
     */
    private function tambahNama(Graph $graph, string $subjek, ?Literal $nama): void
    {
        $this->tambahLiteral($graph, $subjek, self::SDP.'name', $nama);
        $this->tambahLiteral($graph, $subjek, self::RDFS_LABEL, $nama);
    }

    /**
     * Teks `@id`; `null` atau string kosong (termasuk spasi saja) tidak menghasilkan triple.
     */
    private function literalTeks(mixed $nilai): ?Literal
    {
        $isi = $this->teksBersih($nilai);
        if ($isi === '') {
            return null;
        }

        return Literal::create($isi, 'id');
    }

    /**
     * Literal bertipe; `null` atau nilai kosong tidak menghasilkan triple.
     */
    private function literalBertipe(mixed $nilai, string $datatype): ?Literal
    {
        if ($nilai === null) {
            return null;
        }

        if (is_bool($nilai)) {
            return Literal::create($nilai, null, $datatype);
        }

        if (is_int($nilai) || is_float($nilai)) {
            return Literal::create($nilai, null, $datatype);
        }

        $isi = $this->teksBersih($nilai);
        if ($isi === '') {
            return null;
        }

        return Literal::create($isi, null, $datatype);
    }

    /**
     * Lowercase, non-alfanumerik menjadi `-`, lalu `-` di ujung dibuang.
     *
     * Slug kosong ditolak: tanpa galat, dua nama non-latin (mis. aksara non-ASCII)
     * akan menyatu ke satu IRI seperti `res:province/` tanpa ada yang menyadarinya.
     */
    private function slug(string $teks): string
    {
        $slug = strtolower(trim($teks));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');

        if ($slug === '') {
            throw new InvalidArgumentException(
                "Nama \"{$teks}\" tidak menghasilkan slug IRI yang sah; gunakan nama berhuruf latin/angka"
            );
        }

        return $slug;
    }

    private function nomorBab(mixed $chapter): ?int
    {
        if (is_int($chapter)) {
            return $chapter >= 1 ? $chapter : null;
        }

        if (is_string($chapter) && ctype_digit(trim($chapter))) {
            $nomor = (int) trim($chapter);

            return $nomor >= 1 ? $nomor : null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function babDariKosakata(int $index): array
    {
        foreach ($this->daftar($this->vocab['chapters'] ?? null) as $bab) {
            if (is_array($bab) && (int) ($bab['index'] ?? 0) === $index) {
                return $bab;
            }
        }

        return [];
    }

    /**
     * @return array<int, mixed>
     */
    private function daftar(mixed $nilai): array
    {
        if (! is_array($nilai)) {
            return [];
        }

        return array_values($nilai);
    }

    private function teksBersih(mixed $nilai): string
    {
        return is_scalar($nilai) ? trim((string) $nilai) : '';
    }

    private function pastikanSlugUnik(): void
    {
        $terlihat = [];

        foreach ($this->records as $record) {
            $slug = $this->teksBersih($record['slug'] ?? null);

            if ($slug === '') {
                throw new InvalidArgumentException('slug museum kosong; dua entitas akan saling menimpa');
            }

            if (isset($terlihat[$slug])) {
                throw new InvalidArgumentException("slug museum duplikat: {$slug}");
            }

            $terlihat[$slug] = true;
        }
    }

    /**
     * Kegagalan I/O dan JSON rusak adalah `RuntimeException`, bukan
     * `InvalidArgumentException` — yang terakhir hanya untuk argumen pemanggil
     * (mis. slug kosong/duplikat).
     *
     * @return array<int|string, mixed>
     */
    public static function bacaJson(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Berkas tidak ditemukan: {$path}");
        }

        if (! is_readable($path)) {
            throw new RuntimeException("Berkas tidak bisa dibaca: {$path}");
        }

        $isi = file_get_contents($path);
        if ($isi === false) {
            throw new RuntimeException("Berkas tidak bisa dibaca: {$path}");
        }

        $data = json_decode($isi, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException(
                "JSON tidak valid: {$path} (".json_last_error_msg().')'
            );
        }

        if (! is_array($data)) {
            throw new RuntimeException(
                "JSON tidak valid: {$path} (isi puncak harus objek atau larik JSON)"
            );
        }

        return $data;
    }
}
