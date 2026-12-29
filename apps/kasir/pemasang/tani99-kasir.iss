; Pemasang Kasir untuk Windows (Inno Setup 6.3+). Dibuat oleh .github/workflows/pemasang-windows.yml:
;   iscc /DVersi=0.2.0 /DSumber=<folder Release> /DHasil=<folder hasil> tani99-kasir.iss

#ifndef Versi
  #error Versi wajib diisi
#endif
#ifndef Sumber
  #error Sumber wajib diisi
#endif
#ifndef Hasil
  #define Hasil "."
#endif

[Setup]
; AppId tidak boleh berubah: dari sinilah Windows tahu pemasang baru memperbarui yang lama.
AppId={{7C1B5B0E-9C1D-4D57-9F6B-3A0B99A9C5E1}
AppName=Tani 99 Kasir
AppVersion={#Versi}
AppVerName=Tani 99 Kasir {#Versi}
AppPublisher=Tani 99
VersionInfoVersion={#Versi}
DefaultDirName={autopf}\Tani 99 Kasir
DisableProgramGroupPage=yes
DisableDirPage=yes
DisableWelcomePage=no
PrivilegesRequired=admin
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
; Sama dengan mutex di windows/runner/main.cpp: jangan mengganti berkas selama Kasir terbuka.
AppMutex=id.tani99.kasir
CloseApplications=no
OutputDir={#Hasil}
OutputBaseFilename=Pasang-Tani99-Kasir-{#Versi}
SetupIconFile=..\windows\runner\resources\app_icon.ico
UninstallDisplayIcon={app}\tani99_kasir.exe
UninstallDisplayName=Tani 99 Kasir
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern

[InstallDelete]
; Aset versi lama. Ini folder bawaan aplikasi, bukan data kasir (data ada di %APPDATA%, lihat K-902).
Type: filesandordirs; Name: "{app}\data"

[Files]
Source: "{#Sumber}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Tasks]
Name: "desktop"; Description: "Buat ikon Kasir di Desktop"

[Icons]
Name: "{autoprograms}\Tani 99 Kasir"; Filename: "{app}\tani99_kasir.exe"
Name: "{autodesktop}\Tani 99 Kasir"; Filename: "{app}\tani99_kasir.exe"; Tasks: desktop

[Run]
Filename: "{app}\tani99_kasir.exe"; Description: "Buka Tani 99 Kasir sekarang"; Flags: nowait postinstall skipifsilent

[Messages]
SetupAppTitle=Pasang Tani 99 Kasir
SetupWindowTitle=Pasang %1
UninstallAppTitle=Hapus Tani 99 Kasir
UninstallAppFullTitle=Hapus %1
ButtonBack=< &Kembali
ButtonNext=&Lanjut >
ButtonInstall=&Pasang
ButtonCancel=Batal
ButtonFinish=&Selesai
ButtonYes=&Ya
ButtonNo=&Tidak
WelcomeLabel1=Pasang Tani 99 Kasir
WelcomeLabel2=[name/ver] akan dipasang di komputer ini.%n%nKalau Kasir sudah pernah dipasang, versinya diperbarui. Pendaftaran perangkat, setelan printer, dan penjualan yang belum terkirim tetap ada.
ClickNext=Tekan Lanjut untuk meneruskan, atau Batal untuk keluar.
WizardSelectTasks=Pilihan tambahan
SelectTasksDesc=Apa lagi yang perlu dibuat?
SelectTasksLabel2=Centang yang diinginkan, lalu tekan Lanjut.
WizardReady=Siap dipasang
ReadyLabel1=[name] siap dipasang di komputer ini.
ReadyLabel2a=Tekan Pasang untuk mulai, atau Kembali untuk mengubah pilihan.
ReadyLabel2b=Tekan Pasang untuk mulai.
ReadyMemoTasks=Pilihan tambahan:
WizardPreparing=Menyiapkan
PreparingDesc=Menyiapkan pemasangan [name].
WizardInstalling=Memasang
InstallingLabel=Tunggu sebentar, [name] sedang dipasang.
StatusExtractFiles=Menyalin berkas...
StatusCreateIcons=Membuat ikon...
StatusRollback=Membatalkan perubahan...
FinishedHeadingLabel=[name] sudah terpasang
FinishedLabel=Buka Kasir lewat ikon di Desktop atau menu Start.
FinishedLabelNoIcons=[name] sudah terpasang.
ClickFinish=Tekan Selesai untuk menutup.
ExitSetupTitle=Batal memasang
ExitSetupMessage=Pemasangan belum selesai. Kalau ditutup sekarang, Kasir tidak terpasang.%n%nTutup pemasang?
SetupAppRunningError=Kasir masih terbuka.%n%nTutup dulu jendela Kasir, lalu tekan OK. Tekan Batal untuk keluar.
UninstallAppRunningError=Kasir masih terbuka.%n%nTutup dulu jendela Kasir, lalu tekan OK. Tekan Batal untuk keluar.
OnlyOnTheseArchitectures=Kasir hanya bisa dipasang di Windows 64-bit.
WinVersionTooLowError=Kasir perlu Windows 10 atau lebih baru.
ConfirmUninstall=Hapus %1 dari komputer ini?%n%nData kasir (pendaftaran perangkat, setelan printer, penjualan yang belum terkirim) tidak ikut dihapus.
UninstallStatusLabel=Tunggu sebentar, %1 sedang dihapus.
UninstalledAll=%1 sudah dihapus.
