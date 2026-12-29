# Uji pemasang di Windows sungguhan (GitHub Actions): pasang, buka, tolak saat terbuka, perbarui, hapus.
# Jangan dijalankan di komputer kasir: aplikasi yang terpasang akan dihapus.
param([Parameter(Mandatory)][string]$Pemasang, [Parameter(Mandatory)][string]$Versi, [Parameter(Mandatory)][string]$Gambar)
$ErrorActionPreference = 'Stop'

$folder = Join-Path $env:ProgramFiles 'Tani 99 Kasir'
$exe = Join-Path $folder 'tani99_kasir.exe'
$data = Join-Path $env:APPDATA 'id.tani99\tani99_kasir'
$penanda = Join-Path $data 'uji_penanda.json'

function Pastikan($benar, $apa) { if (-not $benar) { throw "GAGAL: $apa" }; Write-Host "lulus: $apa" }
function Pasang { (Start-Process $Pemasang '/VERYSILENT /SUPPRESSMSGBOXES /NORESTART /TASKS=desktop' -Wait -PassThru).ExitCode }
function Potret($nama) {
  Add-Type -AssemblyName System.Windows.Forms, System.Drawing
  $layar = [System.Windows.Forms.Screen]::PrimaryScreen.Bounds
  $bmp = New-Object System.Drawing.Bitmap $layar.Width, $layar.Height
  [System.Drawing.Graphics]::FromImage($bmp).CopyFromScreen($layar.Location, [System.Drawing.Point]::Empty, $layar.Size)
  $bmp.Save((Join-Path $Gambar $nama))
}
New-Item -ItemType Directory -Force $Gambar | Out-Null

# Halaman pemasang, supaya teksnya bisa dilihat mata
$wizard = Start-Process $Pemasang -PassThru
Start-Sleep 6
Potret 'pemasang.png'
Get-Process | Where-Object { $_.ProcessName -like 'Pasang-Tani99-Kasir*' } | Stop-Process -Force
Start-Sleep 2

Pastikan ((Pasang) -eq 0) 'pemasang selesai tanpa galat'
Pastikan (Test-Path $exe) 'aplikasi ada di Program Files'
foreach ($dll in 'msvcp140.dll', 'vcruntime140.dll', 'vcruntime140_1.dll', 'flutter_windows.dll') {
  Pastikan (Test-Path (Join-Path $folder $dll)) "$dll ikut terpasang"
}
Pastikan ((Get-Item $exe).VersionInfo.ProductVersion -like "$Versi*") "versi aplikasi $Versi"
Pastikan (Test-Path (Join-Path ([Environment]::GetFolderPath('CommonDesktopDirectory')) 'Tani 99 Kasir.lnk')) 'ikon Desktop ada'
Pastikan (Test-Path (Join-Path ([Environment]::GetFolderPath('CommonPrograms')) 'Tani 99 Kasir.lnk')) 'ikon menu Start ada'

$app = Start-Process $exe -PassThru
Start-Sleep 15
$app.Refresh()
Pastikan (-not $app.HasExited) 'aplikasi tetap terbuka setelah 15 detik'
Pastikan ($app.MainWindowTitle -eq 'Tani 99 Kasir') "judul jendela benar ($($app.MainWindowTitle))"
Potret 'kasir.png'

$kedua = Start-Process $exe -PassThru
Pastikan ($kedua.WaitForExit(10000)) 'jendela kedua menutup sendiri'
Pastikan (@(Get-Process tani99_kasir).Count -eq 1) 'hanya satu Kasir berjalan'

Pastikan ((Pasang) -ne 0) 'pemasang menolak selama Kasir terbuka'
Pastikan (-not $app.HasExited) 'Kasir tidak ditutup paksa oleh pemasang'
Stop-Process $app -Force
$app.WaitForExit()

New-Item -ItemType Directory -Force $data | Out-Null
Set-Content $penanda '{"uji":true}'
Pastikan ((Pasang) -eq 0) 'memasang ulang di atas versi lama berhasil'
Pastikan (Test-Path $penanda) 'data kasir utuh setelah memperbarui'

$hapus = Start-Process (Join-Path $folder 'unins000.exe') '/VERYSILENT /SUPPRESSMSGBOXES /NORESTART' -Wait -PassThru
Pastikan ($hapus.ExitCode -eq 0) 'penghapusan selesai tanpa galat'
Start-Sleep 3
Pastikan (-not (Test-Path $exe)) 'aplikasi terhapus'
Pastikan (Test-Path $penanda) 'data kasir utuh setelah dihapus'
