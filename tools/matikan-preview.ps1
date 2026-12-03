# Matikan preview Ardson Maritime (server + tunnel) memakai PID tersimpan.
#
# Pakai:
#   powershell -ExecutionPolicy Bypass -File tools\matikan-preview.ps1

$ErrorActionPreference = 'SilentlyContinue'
$outDir = Join-Path $PSScriptRoot 'out'
$pidFile = Join-Path $outDir 'pid.json'

if (-not (Test-Path $pidFile)) {
    Write-Host 'Tidak ada tools\out\pid.json - preview memang belum jalan.'
    exit 0
}

$info = Get-Content $pidFile -Raw | ConvertFrom-Json
foreach ($name in 'tunnel', 'server') {
    $procId = $info.$name
    if (-not $procId) { continue }
    $p = Get-Process -Id $procId -ErrorAction SilentlyContinue
    if ($p) {
        Stop-Process -Id $procId -Force
        Write-Host "Dihentikan: $name (PID $procId)"
    } else {
        Write-Host "Sudah mati: $name (PID $procId)"
    }
}

Remove-Item $pidFile -Force
Write-Host 'Preview berhenti.'
