<?php

namespace App\Semantic;

class FakeSparqlRunner
{
    public const SDP = 'https://museumsumatera.id/ontology#';
    public const RES = 'https://museumsumatera.id/resource/';

    private const MUSEUMS = [
        ['slug' => 'museum-negeri-aceh', 'name' => 'Museum Negeri Aceh', 'city' => 'Banda Aceh', 'province' => 'Aceh', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'kolonial', 'year' => 1915, 'chapter' => 1, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-tsunami-aceh', 'name' => 'Museum Tsunami Aceh', 'city' => 'Banda Aceh', 'province' => 'Aceh', 'themes' => ['sejarah-alam', 'seni-budaya'], 'era' => 'modern', 'year' => 2007, 'chapter' => 1, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-cut-nyak-dhien', 'name' => 'Museum Cut Nyak Dhien', 'city' => 'Aceh Besar', 'province' => 'Aceh', 'themes' => ['perjuangan'], 'era' => 'kolonial', 'year' => 1983, 'chapter' => 1, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-malikussaleh', 'name' => 'Museum Malikussaleh', 'city' => 'Aceh Utara', 'province' => 'Aceh', 'themes' => ['arkeologi', 'etnografi'], 'era' => 'pra-kolonial', 'year' => 2011, 'chapter' => 1, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-negeri-sumatera-utara', 'name' => 'Museum Negeri Provinsi Sumatera Utara', 'city' => 'Medan', 'province' => 'Sumatera Utara', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'kemerdekaan', 'year' => 1954, 'chapter' => 2, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-huta-bolon-simanindo', 'name' => 'Museum Huta Bolon Simanindo', 'city' => 'Samosir', 'province' => 'Sumatera Utara', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'kolonial', 'year' => 1969, 'chapter' => 2, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-tb-silalahi-center', 'name' => 'Museum TB Silalahi Center', 'city' => 'Toba', 'province' => 'Sumatera Utara', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'modern', 'year' => 2008, 'chapter' => 2, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-sisingamangaraja-xii', 'name' => 'Museum Sisingamangaraja XII', 'city' => 'Toba', 'province' => 'Sumatera Utara', 'themes' => ['perjuangan'], 'era' => 'kolonial', 'year' => null, 'chapter' => 2, 'status' => 'perlu-verifikasi', 'related' => []],
        ['slug' => 'museum-daerah-deli-serdang', 'name' => 'Museum Daerah Deli Serdang', 'city' => 'Deli Serdang', 'province' => 'Sumatera Utara', 'themes' => ['etnografi', 'arkeologi'], 'era' => 'kemerdekaan', 'year' => 2001, 'chapter' => 2, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-sang-nila-utama', 'name' => 'Museum Sang Nila Utama', 'city' => 'Pekanbaru', 'province' => 'Riau', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'kemerdekaan', 'year' => 1991, 'chapter' => 3, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-sultan-sulaiman-badrul-alamsyah', 'name' => 'Museum Sultan Sulaiman Badrul Alamsyah', 'city' => 'Tanjungpinang', 'province' => 'Kepulauan Riau', 'themes' => ['etnografi', 'arkeologi'], 'era' => 'kolonial', 'year' => 2009, 'chapter' => 3, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-linggam-cahaya', 'name' => 'Museum Linggam Cahaya', 'city' => 'Lingga', 'province' => 'Kepulauan Riau', 'themes' => ['etnografi', 'arkeologi'], 'era' => 'kolonial', 'year' => 2002, 'chapter' => 3, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-istana-siak', 'name' => 'Museum Istana Siak Sri Indrapura', 'city' => 'Siak', 'province' => 'Riau', 'themes' => ['seni-budaya', 'arkeologi'], 'era' => 'kolonial', 'year' => 1989, 'chapter' => 3, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-adityawarman', 'name' => 'Museum Adityawarman', 'city' => 'Padang', 'province' => 'Sumatera Barat', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'kemerdekaan', 'year' => 1974, 'chapter' => 4, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-rumah-kelahiran-buya-hamka', 'name' => 'Museum Rumah Kelahiran Buya Hamka', 'city' => 'Agam', 'province' => 'Sumatera Barat', 'themes' => ['seni-budaya'], 'era' => 'kolonial', 'year' => 2001, 'chapter' => 4, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-tuanku-imam-bonjol', 'name' => 'Museum Tuanku Imam Bonjol', 'city' => 'Pasaman', 'province' => 'Sumatera Barat', 'themes' => ['perjuangan'], 'era' => 'kolonial', 'year' => 1990, 'chapter' => 4, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-kereta-api-sawahlunto', 'name' => 'Museum Kereta Api Sawahlunto', 'city' => 'Sawahlunto', 'province' => 'Sumatera Barat', 'themes' => ['sains-teknologi', 'sejarah-alam'], 'era' => 'kolonial', 'year' => 2003, 'chapter' => 4, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-negeri-jambi', 'name' => 'Museum Negeri Jambi', 'city' => 'Jambi', 'province' => 'Jambi', 'themes' => ['etnografi', 'arkeologi'], 'era' => 'kemerdekaan', 'year' => 1981, 'chapter' => 5, 'status' => 'terverifikasi', 'related' => ['museum-siginjai']],
        ['slug' => 'museum-siginjai', 'name' => 'Museum Siginjai', 'city' => 'Jambi', 'province' => 'Jambi', 'themes' => ['etnografi', 'arkeologi'], 'era' => 'kemerdekaan', 'year' => 1988, 'chapter' => 5, 'status' => 'perlu-verifikasi', 'related' => ['museum-negeri-jambi']],
        ['slug' => 'museum-negeri-bengkulu', 'name' => 'Museum Negeri Bengkulu', 'city' => 'Bengkulu', 'province' => 'Bengkulu', 'themes' => ['etnografi', 'sejarah-alam'], 'era' => 'kemerdekaan', 'year' => 1978, 'chapter' => 5, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'rumah-pengasingan-bung-karno', 'name' => 'Rumah Pengasingan Bung Karno', 'city' => 'Bengkulu', 'province' => 'Bengkulu', 'themes' => ['perjuangan'], 'era' => 'kolonial', 'year' => 1938, 'chapter' => 5, 'status' => 'perlu-verifikasi', 'related' => []],
        ['slug' => 'museum-negeri-sumatera-selatan', 'name' => 'Museum Negeri Sumatera Selatan Balaputra Dewa', 'city' => 'Palembang', 'province' => 'Sumatera Selatan', 'themes' => ['arkeologi', 'etnografi'], 'era' => 'kemerdekaan', 'year' => 1978, 'chapter' => 6, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-sultan-mahmud-badaruddin-ii', 'name' => 'Museum Sultan Mahmud Badaruddin II', 'city' => 'Palembang', 'province' => 'Sumatera Selatan', 'themes' => ['perjuangan', 'seni-budaya'], 'era' => 'kolonial', 'year' => 2009, 'chapter' => 6, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-taman-purbakala-sriwijaya', 'name' => 'Museum Taman Purbakala Kerajaan Sriwijaya', 'city' => 'Palembang', 'province' => 'Sumatera Selatan', 'themes' => ['arkeologi'], 'era' => 'pra-kolonial', 'year' => 2008, 'chapter' => 6, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-timah-indonesia', 'name' => 'Museum Timah Indonesia', 'city' => 'Pangkalpinang', 'province' => 'Bangka Belitung', 'themes' => ['sains-teknologi', 'sejarah-alam'], 'era' => 'kemerdekaan', 'year' => 1997, 'chapter' => 6, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-negeri-lampung', 'name' => 'Museum Negeri Lampung Ruwa Jurai', 'city' => 'Bandar Lampung', 'province' => 'Lampung', 'themes' => ['etnografi', 'seni-budaya'], 'era' => 'kemerdekaan', 'year' => 1975, 'chapter' => 7, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-ketransmigrasian-lampung', 'name' => 'Museum Ketransmigrasian Lampung', 'city' => 'Pesawaran', 'province' => 'Lampung', 'themes' => ['sains-teknologi', 'seni-budaya'], 'era' => 'modern', 'year' => 2004, 'chapter' => 7, 'status' => 'terverifikasi', 'related' => []],
        ['slug' => 'museum-purbakala-pugung-raharjo', 'name' => 'Museum Purbakala Pugung Raharjo', 'city' => 'Lampung Timur', 'province' => 'Lampung', 'themes' => ['arkeologi'], 'era' => 'pra-kolonial', 'year' => null, 'chapter' => 7, 'status' => 'perlu-verifikasi', 'related' => []],
    ];

    public function run(string $sparql): array
    {
        if (str_contains($sparql, '?iri a sdp:')) {
            return $this->entitas($sparql);
        }

        if (str_contains($sparql, 'ORDER BY DESC(?jumlah)')) {
            return $this->provinsiTerbanyak();
        }

        if (str_contains($sparql, 'GROUP BY ?provinsi')) {
            return $this->jumlahPerProvinsi();
        }

        if (str_contains($sparql, 'sdp:relatedMuseum')) {
            return $this->museumTerkait($sparql);
        }

        if (str_contains($sparql, 'sdp:establishedYear')) {
            return $this->tahunBerdiri($sparql);
        }

        if (str_contains($sparql, 'FILTER EXISTS')) {
            return $this->museumBertema($sparql);
        }

        if (str_contains($sparql, 'FILTER(STR(?provinsi)')) {
            return $this->museumDiProvinsi($sparql);
        }

        return [];
    }

    private function entitas(string $sparql): array
    {
        $kelas = 'Museum';
        if (preg_match('/\?iri a sdp:(\w+)/', $sparql, $m) === 1) {
            $kelas = $m[1];
        }

        $hasil = [];

        if ($kelas === 'Museum') {
            foreach (self::MUSEUMS as $m) {
                $hasil[] = [
                    'iri' => self::RES.$m['slug'],
                    'label' => $m['name'],
                ];
            }
        } elseif ($kelas === 'Province') {
            foreach ($this->provinsiList() as $p) {
                $hasil[] = [
                    'iri' => self::RES.'province-'.$this->slug($p),
                    'label' => $p,
                ];
            }
        } elseif ($kelas === 'Theme') {
            foreach ($this->temaList() as $t) {
                $hasil[] = [
                    'iri' => self::RES.'theme-'.$this->slug($t),
                    'label' => $t,
                ];
            }
        }

        return $hasil;
    }

    private function provinsiList(): array
    {
        $p = array_unique(array_column(self::MUSEUMS, 'province'));
        sort($p);

        return array_values($p);
    }

    private function temaList(): array
    {
        $t = [];
        foreach (self::MUSEUMS as $m) {
            foreach ($m['themes'] as $tema) {
                $t[$tema] = true;
            }
        }
        $daftar = array_keys($t);
        sort($daftar);

        return $daftar;
    }

    private function slug(string $teks): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($teks)), '-');
    }

    private function cariByNama(string $nama): ?array
    {
        foreach (self::MUSEUMS as $m) {
            if (strcasecmp($m['name'], $nama) === 0) {
                return $m;
            }
        }

        return null;
    }

    private function museumDiProvinsi(string $sparql): array
    {
        if (preg_match('/FILTER\(STR\(\?provinsi\) = "([^"]*)"\)/', $sparql, $m) !== 1) {
            return [];
        }

        $provinsi = $m[1];
        $hasil = [];

        foreach (self::MUSEUMS as $museum) {
            if (strcasecmp($museum['province'], $provinsi) !== 0) {
                continue;
            }
            $hasil[] = [
                'museum' => self::RES.$museum['slug'],
                'nama' => $museum['name'],
                'kota' => $museum['city'],
                'provinsi' => $museum['province'],
            ];
        }

        usort($hasil, fn (array $a, array $b): int => strcasecmp($a['nama'], $b['nama']));

        return $hasil;
    }

    private function museumBertema(string $sparql): array
    {
        if (preg_match('/FILTER\(STR\(\?temaFilterLabel\) = "([^"]*)"\)/', $sparql, $m) !== 1) {
            return [];
        }

        $tema = $m[1];
        $hasil = [];

        foreach (self::MUSEUMS as $museum) {
            foreach ($museum['themes'] as $t) {
                if (strcasecmp($t, $tema) === 0) {
                    $hasil[] = [
                        'museum' => self::RES.$museum['slug'],
                        'nama' => $museum['name'],
                    ];
                    break;
                }
            }
        }

        usort($hasil, fn (array $a, array $b): int => strcasecmp($a['nama'], $b['nama']));

        return $hasil;
    }

    private function jumlahPerProvinsi(): array
    {
        $hitung = [];
        foreach (self::MUSEUMS as $museum) {
            $hitung[$museum['province']] = ($hitung[$museum['province']] ?? 0) + 1;
        }
        ksort($hitung);

        $hasil = [];
        foreach ($hitung as $provinsi => $jumlah) {
            $hasil[] = ['provinsi' => $provinsi, 'jumlah' => (string) $jumlah];
        }

        return $hasil;
    }

    private function provinsiTerbanyak(): array
    {
        $hitung = [];
        foreach (self::MUSEUMS as $museum) {
            $hitung[$museum['province']] = ($hitung[$museum['province']] ?? 0) + 1;
        }

        arsort($hitung);
        $provinsi = array_key_first($hitung);

        return [['provinsi' => (string) $provinsi, 'jumlah' => (string) $hitung[$provinsi]]];
    }

    private function tahunBerdiri(string $sparql): array
    {
        $nama = null;

        if (preg_match('/FILTER\(STR\(\?nama\) = "([^"]*)"\)/', $sparql, $m) === 1) {
            $nama = $m[1];
        } elseif (preg_match('/<'.preg_quote(self::RES, '/').'([^>]+)>/', $sparql, $m) === 1) {
            foreach (self::MUSEUMS as $museum) {
                if ($museum['slug'] === $m[1]) {
                    $nama = $museum['name'];
                    break;
                }
            }
        }

        if ($nama === null) {
            return [];
        }

        $museum = $this->cariByNama($nama);
        if ($museum === null) {
            return [];
        }

        $baris = ['nama' => $museum['name']];
        if ($museum['year'] !== null) {
            $baris['tahun'] = (string) $museum['year'];
        }

        return [$baris];
    }

    private function museumTerkait(string $sparql): array
    {
        $slugAsal = null;

        if (preg_match('/FILTER\(STR\(\?asalLabel\) = "([^"]*)"\)/', $sparql, $m) === 1) {
            $museum = $this->cariByNama($m[1]);
            $slugAsal = $museum['slug'] ?? null;
        } elseif (preg_match('/<'.preg_quote(self::RES, '/').'([^>]+)>/', $sparql, $m) === 1) {
            $slugAsal = $m[1];
        }

        if ($slugAsal === null) {
            return [];
        }

        $hasil = [];

        foreach (self::MUSEUMS as $museum) {
            if ($museum['slug'] !== $slugAsal) {
                continue;
            }
            foreach ($museum['related'] as $relSlug) {
                foreach (self::MUSEUMS as $lain) {
                    if ($lain['slug'] === $relSlug) {
                        $hasil[] = [
                            'terkait' => self::RES.$lain['slug'],
                            'nama' => $lain['name'],
                        ];
                    }
                }
            }
        }

        return $hasil;
    }
}
