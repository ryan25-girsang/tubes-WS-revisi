# Apache Jena Fuseki untuk proyek ini

Fuseki dipakai sebagai basis data RDF sekaligus mesin penalaran (reasoner).
Aplikasi Laravel **tidak menyimpan data museum**. Semua data museum ada di Fuseki,
dan Laravel hanya mengirim query SPARQL lewat HTTP.

## Prasyarat

- Java 17 atau lebih baru (`java -version`)
- Apache Jena Fuseki 5.1.0, sudah diekstrak di laptopmu
  (unduh dari https://jena.apache.org/download/)

## Menyalakan

Buka terminal **di folder proyek** (folder tempat `artisan` berada).

1. Isi folder Fuseki kamu, sekali saja per terminal:

   ```powershell
   $env:FUSEKI_HOME = "<folder-fuseki-kamu>"
   ```

   Contoh: `$env:FUSEKI_HOME = "C:\tools\apache-jena-fuseki-5.1.0"`
   Foldernya harus berisi `fuseki-server.jar` dan folder `webapp`.

2. Nyalakan:

   ```powershell
   .\jena\start-fuseki.ps1
   ```

3. Tunggu sampai muncul:

   ```
   Server INFO Started ... on port 3030
   ```

   Biarkan terminal itu terbuka. Buka http://localhost:3030 untuk memastikan hidup.

## Kenapa harus lewat skrip

Dua cara biasa gagal:

| Cara | Masalah |
|---|---|
| `.\fuseki-server.bat` dari folder proyek | `Unable to access jarfile`, karena `.bat` menganggap jar ada di folder kerja |
| `java -jar <path>\fuseki-server.jar` dari folder proyek | `Can't find baseResource`, karena Fuseki mencari folder `webapp` relatif ke folder kerja |

`jena/start-fuseki.ps1` mengisi `FUSEKI_HOME` supaya Fuseki tahu letak folder
`webapp`-nya, lalu menjalankan server dari folder proyek.

Skrip itu **juga** yang menambahkan `--config=jena/config/museum.ttl`. Tanpa
argumen itu Fuseki hidup dan bisa di-query, tetapi **tidak menalar** — lihat
[Gejala dan diagnosis](#gejala-dan-diagnosis). Karena itu jangan menyalakan
Fuseki dengan `java -jar` langsung, sekalipun terlihat berhasil.

## Kenapa harus dari folder proyek

`jena/config/museum.ttl` menyimpan data di `jena/db` (path relatif). Kalau
dijalankan dari folder lain, folder `jena/db` terbentuk di tempat yang salah
dan aplikasi tidak menemukan datanya. Skrip akan menolak jalan kalau kamu tidak
berada di folder proyek.

## Endpoint yang tersedia

| Endpoint | Kegunaan |
|---|---|
| `http://localhost:3030/museum/query` | SPARQL query (SELECT, ASK, CONSTRUCT, DESCRIBE) |
| `http://localhost:3030/museum/update` | SPARQL update |
| `http://localhost:3030/museum/data` | Graph Store Protocol, untuk mengunggah Turtle |

## Mengisi data

Ada **dua** berkas yang harus masuk ke Fuseki, dan urutannya penting:

| Berkas | Isi | Peran |
|---|---|---|
| `ontology/museum-sumatera.ttl` | deklarasi kelas dan properti OWL | membuat `subClassOf` dan `inverseOf` bisa diturunkan |
| `data/museum-sumatera.ttl` | 28 museum dan seluruh data turunannya | data yang ditampilkan aplikasi |

**Hanya mengunggah berkas data tidak cukup.** Tanpa ontologi, Fuseki tidak tahu
`subClassOf`/`inverseOf`, sehingga `sdp:imageOfMuseum` dan `sdp:Museum` tidak
pernah muncul sebagai hasil inferensi.

### Urutan perintah

1. Hasilkan berkas data dari `data/museums.json`:

   ```powershell
   php artisan museum:rdf
   ```

   Perintah itu menulis `data/museum-sumatera.ttl` (4362 triple) dan mencetak
   rekap jumlahnya. Berkas ini **tidak di-commit** — ia ada di `.gitignore`
   karena sepenuhnya turunan dari `data/museums.json` + `data/vocabularies.json`
   dan header-nya memuat timestamp. Jadi di clone baru, berkas ini **belum ada**
   dan langkah ini wajib dijalankan **sebelum** unggah.

2. Pastikan Fuseki sudah menyala (lihat [Menyalakan](#menyalakan)), lalu unggah
   **keduanya** dengan satu perintah:

   ```powershell
   php artisan museum:upload
   ```

   `museum:upload` mengosongkan default graph (`CLEAR DEFAULT`) lalu mengunggah
   **ontologi lebih dulu, baru data**. Unggahan memakai `POST` (append), bukan
   `PUT` (replace), sehingga unggahan data tidak menghapus ontologi yang baru
   masuk.

### Kenapa tidak memakai `curl` manual

Mengunggah dengan `curl.exe ... --data-binary "@data/museum-sumatera.ttl"` hanya
mengirim **data**, bukan ontologi. Hasilnya dataset berisi 4362 triple data tanpa
deklarasi OWL, dan seluruh inferensi (`subClassOf`, `inverseOf`) mati. Karena itu
pakai `museum:upload`; kalau memang harus manual, kirim **dua** request berurutan:
ontologi dulu, lalu data.

### Kode keluar `museum:upload`

| Kode | Arti |
|---|---|
| `0` | Sukses: ontologi dan data sudah masuk |
| `2` | Berhenti **sebelum** menyentuh Fuseki: endpoint belum diisi, berkas hilang, tidak terbaca, atau **kosong** |
| `1` | Fuseki menolak atau tidak bisa dihubungi |

Perbedaan `2` dan `1` penting karena `CLEAR DEFAULT` bersifat destruktif:
`museum:upload` memeriksa konfigurasi, keberadaan, keterbacaan, **dan isi** kedua
berkas lebih dulu. Kalau ada yang tidak beres, perintah keluar dengan kode `2`
tanpa mengirim satu pun request — dataset lama tetap utuh. Kode `1` berarti
dataset mungkin sudah dikosongkan, jadi Fuseki-nya yang harus dibereskan dulu.

### Mengulang dari kosong

Cukup jalankan ulang perintahnya:

```powershell
php artisan museum:upload
```

Perintah ini **idempoten**: setiap kali dijalankan ia `CLEAR DEFAULT` lebih dulu,
lalu mengunggah ulang ontologi dan data. Tidak perlu mematikan Fuseki, dan tidak
perlu menghapus `jena/db`.

Menghapus folder `jena/db` **hanya** diperlukan bila database benar-benar rusak
(mis. Fuseki gagal start karena TDB2 korup). Kalau sampai itu perlu, **matikan
Fuseki dulu**, baru hapus foldernya. `tdb2:location "jena/db"` adalah path
relatif, jadi menghapus folder saat Fuseki masih hidup akan meninggalkan server
yang menunjuk direktori yang sudah lenyap.

### Kalau kamu sebelumnya menjalankan Fuseki tanpa `--config`

Fuseki **tanpa** `--config` memakai database lain daripada Fuseki **dengan**
`--config`. Keduanya terpisah dan tidak saling mengisi:

| Cara menjalankan | Database yang dipakai |
|---|---|
| `java -jar fuseki-server.jar` (tanpa `--config`) | `run/databases/museum` di dalam folder `FUSEKI_HOME` (auto-load) |
| `.\jena\start-fuseki.ps1` (dengan `--config`) | `jena/db` di dalam folder proyek |

Jadi saat pertama kali kamu beralih ke `.\jena\start-fuseki.ps1`, `jena/db` bisa
masih kosong atau baru berisi aksioma ontologi saja. **Total triple akan jauh
lebih kecil dari 7625, dan `sdp:Museum` tetap 0** — itu bukan tanda konfigurasi
salah, hanya datanya belum diunggah ke database yang baru.

Perbaikannya: jalankan `php artisan museum:upload` sekali. Database lama tidak
dihapus dan tidak tersentuh, jadi tidak ada data yang hilang.

## Reasoner

`jena/config/museum.ttl` memakai `OWLMicroFBRuleReasoner`. Ini yang membuat
`inverseOf`, `SymmetricProperty`, dan `subClassOf` di ontologi benar-benar
menghasilkan triple baru saat query dijalankan.

Contoh pasangan yang bergantung pada reasoner: `sdp:hasImage` dan
`sdp:imageOfMuseum` (`ontology/museum-sumatera.ttl:212-218`) saling
`owl:inverseOf`. Data hanya menulis salah satu arah; arah sebaliknya baru muncul
sebagai hasil inferensi.

Jangan diganti dengan `RDFSExptRuleReasoner`. Reasoner itu hanya menurunkan
`subClassOf`, sehingga `sdp:imageOfMuseum` tidak akan pernah muncul sebagai
kebalikan dari `sdp:hasImage`.

## Gejala dan diagnosis

Gejala paling umum: **graf ada isinya, tetapi hasil query tidak sesuai harapan.**

Periksa dulu apakah Fuseki benar-benar dijalankan dengan `--config`. Tanpa
argumen itu `OWLMicroFBRuleReasoner` tidak aktif, dan tidak ada satu pun triple
hasil inferensi. Ingat bahwa `sdp:Museum` **tidak pernah ditulis eksplisit** di
data — data hanya menulis subkelas spesifiknya (`sdp:StateMuseum`,
`sdp:SiteMuseum`, `sdp:PrivateMuseum`). Tanpa reasoner, query `?s a sdp:Museum`
mengembalikan **0**.

Angka berikut diukur pada Fuseki 5.1.0 dengan berkas data 4362 triple yang sama:

| Ontologi | `--config` | total triple | `sdp:Museum` | `sdp:StateMuseum` | `sdp:imageOfMuseum` |
|---|---|---|---|---|---|
| terpatch | tidak | 4700 | 0 | 18 | 0 |
| terpatch | ya | 7625 | 28 | 18 | 75 |
| cacat (domain `sdp:imageUrl` dikembalikan) | ya | 8007 | 103 | 18 | 75 |

Bacaan:

- **`sdp:Museum` = 0** → reasoner mati. Fuseki dijalankan **tanpa `--config`**.
  Perbaikan: matikan Fuseki, lalu nyalakan lewat `.\jena\start-fuseki.ps1`.
- **`sdp:Museum` = 28** → benar.
- **`sdp:Museum` = 103** → reasoner hidup, tetapi patch `sdp:imageUrl` belum
  diterapkan pada ontologi (domain `sdp:imageUrl` masih ada sehingga museum
  ikut tertarik sebagai subjek).

`sdp:StateMuseum` = **18** di ketiga kondisi, jadi pakai sebagai **kontrol**:
bila `sdp:StateMuseum` = 18 tetapi `sdp:Museum` = 0, datanya sudah masuk dengan
benar dan hanya reasoner-nya yang mati. Total triple 4700 juga cocok dengan
kondisi itu — 338 triple ontologi + 4362 triple data, tanpa tambahan inferensi.

Kueri pembuktian:

```powershell
curl.exe -s -X POST "http://localhost:3030/museum/query" `
  -H "Accept: application/sparql-results+json" `
  --data-urlencode "query=PREFIX sdp: <https://museumsumatera.id/ontology#> SELECT (COUNT(DISTINCT ?s) AS ?n) WHERE { ?s a sdp:Museum }"
```

Hasil yang benar: `28`.
