# Menyalakan Apache Jena Fuseki untuk proyek ini.
#
# Cara pakai (dari folder proyek):
#   1. Isi dulu folder tempat kamu mengekstrak Fuseki, sekali saja:
#        $env:FUSEKI_HOME = "<folder-fuseki-kamu>"
#      Contoh: $env:FUSEKI_HOME = "C:\tools\apache-jena-fuseki-5.1.0"
#   2. Jalankan:
#        .\jena\start-fuseki.ps1
#
# Skrip ini wajib dijalankan dari folder proyek, karena jena/config/museum.ttl
# menyimpan datanya di folder relatif "jena/db".

param(
    [string]$FusekiHome = $env:FUSEKI_HOME,
    [int]$Port = 3030
)

$ErrorActionPreference = "Stop"

if (-not $FusekiHome) {
    Write-Host ""
    Write-Host "FUSEKI_HOME belum diisi." -ForegroundColor Red
    Write-Host ""
    Write-Host "Jalankan dulu (ganti dengan folder Fuseki di laptopmu):"
    Write-Host '  $env:FUSEKI_HOME = "C:\tools\apache-jena-fuseki-5.1.0"'
    Write-Host ""
    Write-Host "Lalu ulangi:"
    Write-Host "  .\jena\start-fuseki.ps1"
    Write-Host ""
    exit 1
}

$jar = Join-Path $FusekiHome "fuseki-server.jar"

if (-not (Test-Path $jar)) {
    Write-Host ""
    Write-Host "Tidak menemukan fuseki-server.jar di:" -ForegroundColor Red
    Write-Host "  $jar"
    Write-Host ""
    Write-Host "Periksa lagi isi FUSEKI_HOME. Foldernya harus berisi fuseki-server.jar dan folder webapp."
    Write-Host ""
    exit 1
}

if (-not (Test-Path "jena\config\museum.ttl")) {
    Write-Host ""
    Write-Host "Tidak menemukan jena\config\museum.ttl." -ForegroundColor Red
    Write-Host ""
    Write-Host "Skrip ini harus dijalankan dari folder proyek (folder tempat artisan berada)."
    Write-Host ""
    exit 1
}

$env:FUSEKI_HOME = $FusekiHome

Write-Host ""
Write-Host "Menyalakan Fuseki dari $FusekiHome"
Write-Host "Data disimpan di jena\db"
Write-Host "Buka http://localhost:$Port setelah muncul tulisan 'Started'" 
Write-Host "Tekan Ctrl+C untuk mematikan."
Write-Host ""

java -jar $jar --config=jena/config/museum.ttl --port=$Port
