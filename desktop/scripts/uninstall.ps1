$ErrorActionPreference = 'Continue'

$desktopDir = Split-Path -Parent $PSScriptRoot

Write-Host '============================================================' -ForegroundColor Cyan
Write-Host '  UNINSTALL APLIKASI DESKTOP TICKETTING'                      -ForegroundColor Cyan
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host ''
Write-Host "Folder aplikasi : $desktopDir"
Write-Host 'Tindakan yang akan dilakukan:'
Write-Host '  1. Menghentikan proses aplikasi Ticketting yang berjalan'
Write-Host '  2. Menghapus shortcut di Desktop, Start Menu, Taskbar, dan Startup Windows'
Write-Host '  3. Menghapus data pengaturan (%APPDATA%\it-support-ticketing-desktop)'
Write-Host '  4. (Opsional) Menghapus seluruh folder aplikasi desktop ini'
Write-Host ''

$confirm = Read-Host 'Lanjutkan uninstall? (Y/N)'
if ($confirm -notin @('Y', 'y')) {
    Write-Host 'Uninstall dibatalkan.' -ForegroundColor Yellow
    exit 0
}

# 1. Hentikan hanya proses electron.exe milik aplikasi ini (aman bagi aplikasi Electron lain)
Write-Host ''
Write-Host '[1/4] Menghentikan proses aplikasi Ticketting...' -ForegroundColor White
$normDir = $desktopDir.TrimEnd('\').ToLowerInvariant()
$procs = Get-CimInstance Win32_Process -Filter "Name='electron.exe'" -ErrorAction SilentlyContinue
$stopped = 0
foreach ($p in $procs) {
    $cmd = [string]$p.CommandLine
    $exe = [string]$p.ExecutablePath
    if (
        ($cmd -and $cmd.ToLowerInvariant().Contains($normDir)) -or
        ($exe -and $exe.ToLowerInvariant().StartsWith($normDir)) -or
        ($cmd -and $cmd.ToLowerInvariant().Contains('it-support-ticketing-desktop'))
    ) {
        Stop-Process -Id $p.ProcessId -Force -ErrorAction SilentlyContinue
        $stopped++
    }
}
if ($stopped -gt 0) {
    Start-Sleep -Milliseconds 800
    Write-Host "      $stopped proses dihentikan." -ForegroundColor Green
} else {
    Write-Host '      Tidak ada proses yang sedang berjalan.' -ForegroundColor DarkGray
}

# 2. Hapus shortcut di Desktop, Start Menu, Startup, dan Taskbar Pinned
Write-Host '[2/4] Menghapus shortcut Desktop, Start Menu, Startup & Taskbar...' -ForegroundColor White
$shortcutPaths = @(
    (Join-Path ([Environment]::GetFolderPath('Desktop')) 'Ticketting.lnk'),
    (Join-Path $env:APPDATA 'Microsoft\Windows\Start Menu\Programs\Ticketting.lnk'),
    (Join-Path ([Environment]::GetFolderPath('Startup')) 'Ticketting.lnk'),
    (Join-Path $env:APPDATA 'Microsoft\Internet Explorer\Quick Launch\User Pinned\TaskBar\Ticketting.lnk'),
    (Join-Path ([Environment]::GetFolderPath('Desktop')) 'IT Support Ticketing.lnk'),
    (Join-Path $env:APPDATA 'Microsoft\Windows\Start Menu\Programs\IT Support Ticketing.lnk'),
    (Join-Path ([Environment]::GetFolderPath('Startup')) 'IT Support Ticketing.lnk'),
    (Join-Path $env:APPDATA 'Microsoft\Internet Explorer\Quick Launch\User Pinned\TaskBar\IT Support Ticketing.lnk')
)

foreach ($lnk in $shortcutPaths) {
    if (Test-Path -LiteralPath $lnk) {
        Remove-Item -LiteralPath $lnk -Force -ErrorAction SilentlyContinue
        Write-Host "      Dihapus: $lnk" -ForegroundColor Green
    }
}

# 3. Hapus folder config/cache userData di %APPDATA%
Write-Host '[3/4] Menghapus pengaturan aplikasi di %APPDATA%...' -ForegroundColor White
$appDataDir = Join-Path $env:APPDATA 'it-support-ticketing-desktop'
if (Test-Path -LiteralPath $appDataDir) {
    Remove-Item -LiteralPath $appDataDir -Recurse -Force -ErrorAction SilentlyContinue
    Write-Host "      Dihapus: $appDataDir" -ForegroundColor Green
} else {
    Write-Host '      Folder pengaturan tidak ditemukan (sudah bersih).' -ForegroundColor DarkGray
}

# Bersihkan cache ikon badge sementara
$badgesDir = Join-Path $desktopDir 'assets\badges'
if (Test-Path -LiteralPath $badgesDir) {
    Remove-Item -LiteralPath $badgesDir -Recurse -Force -ErrorAction SilentlyContinue
}

# 4. Pilihan hapus folder desktop sekaligus
Write-Host ''
$delFolder = Read-Host "[4/4] Hapus juga seluruh folder aplikasi ($desktopDir)? (Y/N)"
if ($delFolder -in @('Y', 'y')) {
    Write-Host '      Menjadwalkan penghapusan folder setelah jendela ini tertutup...' -ForegroundColor Yellow
    $escaped = $desktopDir.Replace('"', '""')
    Start-Process -FilePath 'cmd.exe' `
        -ArgumentList "/c ping 127.0.0.1 -n 3 >nul & rmdir /s /q `"$escaped`"" `
        -WindowStyle Hidden
    Write-Host ''
    Write-Host 'Uninstall selesai! Folder aplikasi akan terhapus dalam 2 detik.' -ForegroundColor Green
} else {
    Write-Host ''
    Write-Host 'Uninstall selesai! Shortcut, Startup, dan pengaturan sudah dibersihkan.' -ForegroundColor Green
    Write-Host 'Folder aplikasi masih disimpan jika ingin digunakan lagi nanti.' -ForegroundColor DarkGray
}
