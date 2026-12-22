# Panduan kunci tanda tangan APK

Android hanya mau memperbarui aplikasi kalau APK barunya bertanda tangan **kunci yang sama**. Kalau kunci hilang, semua PDA dan HP harus menghapus aplikasinya, memasang ulang, lalu didaftarkan lagi. Data di server tidak ikut hilang.

Satu kunci dipakai untuk aplikasi Gudang dan Manajemen. Buat **sekali saja**, oleh pemilik.

## 1. Buat kuncinya

Butuh Java (`keytool`). Di Terminal Mac:

```bash
mkdir -p ~/kunci-tani99 && chmod 700 ~/kunci-tani99
```

```bash
keytool -genkeypair -v -keystore ~/kunci-tani99/tani99.jks -alias tani99 -keyalg RSA -keysize 4096 -validity 10000
```

Kata sandinya dibuat dan disimpan sendiri di pengelola kata sandi. Jangan dikirim lewat chat, dan jangan ditaruh di folder proyek.

## 2. Beri tahu aplikasi di mana kuncinya

Buat berkas `key.properties` di **dua** folder: `apps/gudang/android/` dan `apps/manajemen/android/`. Isinya sama:

```properties
storeFile=/Users/NAMA/kunci-tani99/tani99.jks
storePassword=KATA_SANDI
keyAlias=tani99
keyPassword=KATA_SANDI
```

Berkas ini dan `*.jks` sudah ada di `.gitignore`, jadi tidak ikut ke GitHub. `storeFile` harus alamat lengkap; `~` tidak dikenali.

## 3. Cadangkan (wajib, sebelum APK pertama dipasang)

Simpan `tani99.jks` di dua tempat selain Mac ini, misalnya flashdisk di lemari dan penyimpanan awan pribadi. Kata sandinya disimpan terpisah dari berkasnya.

Catat sidik jarinya, lalu cocokkan dengan salinan cadangan:

```bash
keytool -list -v -keystore ~/kunci-tani99/tani99.jks -alias tani99
```

## 4. Buat APK

Butuh Android SDK. Naikkan `version` di `pubspec.yaml` setiap kali membuat APK baru, lalu:

```bash
cd apps/gudang && flutter build apk --release
```

Hasilnya `build/app/outputs/flutter-apk/app-release.apk`. Untuk Manajemen, ganti foldernya.

Kalau kuncinya belum siap, build berhenti dengan pesan "APK rilis tidak dibuat: kunci tanda tangan belum siap" dan menyebut apa yang kurang. Build debug tidak memerlukan kunci.

**Perangkat yang sudah memasang APK debug** harus menghapus aplikasinya dulu sebelum memasang APK rilis pertama, lalu didaftarkan ulang.

## Kalau kunci bocor

Buat kunci baru, lalu pasang ulang aplikasi di semua perangkat. Orang yang memegang kunci bisa membuat APK palsu yang dianggap pembaruan sah oleh Android.
