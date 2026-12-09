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

Data dihasilkan dari `data/museums.json` oleh perintah Artisan:

```powershell
php artisan museum:rdf
```

Perintah itu menulis `data/museum.ttl`. Setelah Fuseki menyala, unggah:

```powershell
curl.exe -X POST "http://localhost:3030/museum/data" -H "Content-Type: text/turtle" --data-binary "@data/museum.ttl"
```

Kalau ingin mengulang dari kosong, matikan Fuseki lalu hapus folder `jena/db`,
nyalakan lagi, dan unggah ulang.

## Reasoner

`jena/config/museum.ttl` memakai `OWLMicroFBRuleReasoner`. Ini yang membuat
`inverseOf`, `SymmetricProperty`, dan `subClassOf` di ontologi benar-benar
menghasilkan triple baru saat query dijalankan.

Jangan diganti dengan `RDFSExptRuleReasoner`. Reasoner itu hanya menurunkan
`subClassOf`, sehingga `sdp:imageOfMuseum` tidak akan pernah muncul sebagai
kebalikan dari `sdp:museumImage`.
