# Nyalakan preview Ardson Maritime: server Express + tunnel cloudflared (free).
#
# Pakai:
#   powershell -ExecutionPolicy Bypass -File tools\nyalakan-preview.ps1
#
# Hasil: URL https://xxx.trycloudflare.com dicetak di akhir dan disimpan ke
# tools\out\url.txt. Server tetap hidup selama jendela ini tidak ditutup;
# jalankan tools\matikan-preview.ps1 untuk menghentikan semuanya.

param(
    [int]$Port = 8300
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$serverDir = Join-Path $root 'server'
$outDir = Join-Path $PSScriptRoot 'out'
$urlFile = Join-Path $outDir 'url.txt'
$logFile = Join-Path $outDir 'cloudflared.log'
$pidFile = Join-Path $outDir 'pid.json'

New-Item -ItemType Directory -Force -Path $outDir | Out-Null

# --- Prasyarat -------------------------------------------------------------
foreach ($bin in 'node', 'cloudflared') {
    if (-not (Get-Command $bin -ErrorAction SilentlyContinue)) {
        throw "$bin tidak ditemukan di PATH. Pasang dulu."
    }
}
if (-not (Test-Path (Join-Path $serverDir '.env'))) {
    Copy-Item (Join-Path $serverDir '.env.example') (Join-Path $serverDir '.env')
    throw "server\.env belum ada - templat sudah disalin. Isi ADMIN_PASSWORD, ADMIN_TOKENS, CV_ENCRYPTION_KEY lalu jalankan lagi."
}
if (-not (Test-Path (Join-Path $serverDir 'node_modules'))) {
    Write-Host 'Memasang dependensi npm...'
    Push-Location $serverDir
    npm install --no-audit --no-fund
    Pop-Location
}

# Port sudah dipakai? Berarti preview lama masih jalan.
$busy = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
if ($busy) {
    Write-Host "Port $Port sudah dipakai (PID $($busy.OwningProcess)). Hentikan dulu: tools\matikan-preview.ps1"
    exit 1
}

# --- 1. Server -------------------------------------------------------------
Write-Host "Menjalankan API + static di http://127.0.0.1:$Port ..."
$node = Start-Process -FilePath 'node' `
    -ArgumentList '--env-file=.env', 'server.js' `
    -WorkingDirectory $serverDir `
    -WindowStyle Hidden -PassThru
$serverPid = $node.Id

$ready = $false
for ($i = 0; $i -lt 40; $i++) {
    Start-Sleep -Milliseconds 500
    try {
        $r = Invoke-WebRequest -Uri "http://127.0.0.1:$Port/api/v1/jobs" -UseBasicParsing -TimeoutSec 3
        if ($r.StatusCode -eq 200) { $ready = $true; break }
    } catch { }
}
if (-not $ready) {
    Stop-Process -Id $serverPid -Force -ErrorAction SilentlyContinue
    throw "Server tidak siap dalam 20 detik. Jalankan manual: cd server; node --env-file=.env server.js"
}
Write-Host 'Server siap.'

# --- 2. Tunnel -------------------------------------------------------------
Write-Host 'Membuka tunnel cloudflared...'
$cf = Start-Process -FilePath 'cloudflared' `
    -ArgumentList 'tunnel', '--url', "http://127.0.0.1:$Port", '--no-autoupdate' `
    -RedirectStandardError $logFile -RedirectStandardOutput "$logFile.out" `
    -WindowStyle Hidden -PassThru
$tunnelPid = $cf.Id

$url = $null
for ($i = 0; $i -lt 60; $i++) {
    Start-Sleep -Milliseconds 500
    if (Test-Path $logFile) {
        $m = Select-String -Path $logFile -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -AllMatches -ErrorAction SilentlyContinue
        if ($m) { $url = $m.Matches[0].Value; break }
    }
}
if (-not $url) {
    Stop-Process -Id $tunnelPid -Force -ErrorAction SilentlyContinue
    Stop-Process -Id $serverPid -Force -ErrorAction SilentlyContinue
    throw "URL tunnel tidak muncul. Lihat $logFile"
}

$url | Set-Content -Path $urlFile -NoNewline
@{ server = $serverPid; tunnel = $tunnelPid; url = $url; port = $Port } |
    ConvertTo-Json | Set-Content -Path $pidFile

Write-Host ''
Write-Host "PREVIEW  $url"
Write-Host "ADMIN    $url/admin/login.html"
Write-Host "LOKAL    http://127.0.0.1:$Port"
Write-Host ''
Write-Host 'Catatan: data in-memory, hilang saat server restart. Tutup dengan tools\matikan-preview.ps1'
