<?php

return [
    // Rahasia hash PIN (K-102). Wajib diisi di .env.
    'pin_pepper' => env('PIN_PEPPER'),

    // Masa berlaku kode pendaftaran perangkat (menit).
    'kode_daftar_menit' => 15,

    // Masa berlaku token pengguna setelah login PIN (jam), per jenis perangkat.
    'sesi_jam' => [
        'kasir' => 16,
        'gudang' => 16,
        'manajemen' => 24 * 30,
    ],

    // Backup harian (docs/panduan-server.md). `tujuan` = alamat rclone di luar server ini, misalnya "cadangan:tani99".
    'backup' => [
        'tujuan' => env('BACKUP_TUJUAN'),
        'jam' => env('BACKUP_JAM', '23:30'),
        'db_uji' => env('BACKUP_DB_UJI'), // kosong = <database>_uji_backup
        'rclone' => env('BACKUP_RCLONE', 'rclone'),
        'rclone_config' => env('BACKUP_RCLONE_CONFIG'),
        'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('BACKUP_MYSQL', 'mysql'),
    ],

    // Nilai awal pengaturan yang bisa diubah owner (prd.md: angka [usulan]).
    // Disimpan di tabel `pengaturan` saat diubah; kalau belum, nilai di sini yang dipakai.
    'pengaturan' => [
        'pin_maks_gagal' => ['nilai' => 5, 'tipe' => 'integer', 'label' => 'PIN salah sebelum perangkat dikunci'],
        'pin_kunci_detik' => ['nilai' => 60, 'tipe' => 'integer', 'label' => 'Lama perangkat dikunci (detik)'],
        'poin_per_rupiah' => ['nilai' => 10000, 'tipe' => 'integer', 'label' => 'Belanja (Rp) untuk 1 poin'],
        'retur_maks_hari' => ['nilai' => 7, 'tipe' => 'integer', 'label' => 'Batas hari retur'],
        'retur_batas_persetujuan' => ['nilai' => 500000, 'tipe' => 'integer', 'label' => 'Retur mulai nilai ini perlu persetujuan (Rp)'],
        'ed_peringatan_kasir_hari' => ['nilai' => 30, 'tipe' => 'integer', 'label' => 'Peringatan kedaluwarsa di kasir (hari)'],
        'ed_peringatan_gudang_hari' => ['nilai' => 90, 'tipe' => 'integer', 'label' => 'Daftar hampir kedaluwarsa (hari)'],
        'selisih_kas_ambang' => ['nilai' => 10000, 'tipe' => 'integer', 'label' => 'Selisih kas ditandai merah di atas (Rp)'],
        'versi_minimum_kasir' => ['nilai' => '0.1.0', 'tipe' => 'string', 'label' => 'Versi minimum aplikasi Kasir'],
        'versi_minimum_gudang' => ['nilai' => '0.1.0', 'tipe' => 'string', 'label' => 'Versi minimum aplikasi Gudang'],
        'versi_minimum_manajemen' => ['nilai' => '0.1.0', 'tipe' => 'string', 'label' => 'Versi minimum aplikasi Manajemen'],
        'toko_nama' => ['nilai' => 'TANI 99', 'tipe' => 'string', 'label' => 'Nama toko di struk'],
        'toko_tagline' => ['nilai' => 'Pestisida & Alat Pertanian', 'tipe' => 'string', 'label' => 'Baris kedua struk'],
        'kas_tombol_cepat' => ['nilai' => '100000;150000;200000;250000', 'tipe' => 'string', 'label' => 'Tombol uang tunai cepat di kasir (Rp, pisah titik koma)'],
        'kas_pecahan' => ['nilai' => '100000;50000;20000;10000;5000;2000;1000', 'tipe' => 'string', 'label' => 'Pecahan uang untuk tutup kas (Rp, pisah titik koma; koin selalu ada)'],
        'katalog_sinkron_detik' => ['nilai' => 60, 'tipe' => 'integer', 'label' => 'Selang sinkron katalog kasir (detik)'],
        'permintaan_cek_detik' => ['nilai' => 60, 'tipe' => 'integer', 'label' => 'Selang memeriksa permintaan cabang di Kasir Toko Pusat (detik)'],
        'otorisasi_berlaku_detik' => ['nilai' => 120, 'tipe' => 'integer', 'label' => 'Masa berlaku otorisasi PIN Owner/Admin (detik)'],
        'penerimaan_batal_hari' => ['nilai' => 0, 'tipe' => 'integer', 'label' => 'Barang masuk bisa dibatalkan sampai (hari setelah dibuat, 0 = hari yang sama)'],
        'suratjalan_selisih_ambang' => ['nilai' => 0, 'tipe' => 'integer', 'label' => 'Selisih surat jalan ditandai di atas (jumlah satuan dasar)'],
        'bon_batas_bawaan' => ['nilai' => 0, 'tipe' => 'integer', 'label' => 'Batas bon pelanggan baru (Rp)'],
        'persetujuan_kasir_berlaku_menit' => ['nilai' => 30, 'tipe' => 'integer', 'label' => 'Masa berlaku izin bon/retur dari HP (menit)'],
        'beranda_terlaris_jumlah' => ['nilai' => 10, 'tipe' => 'integer', 'label' => 'Jumlah produk terlaris yang ditampilkan'],
        'laporan_maks_hari' => ['nilai' => 366, 'tipe' => 'integer', 'label' => 'Periode laporan paling panjang (hari)'],
        'laporan_ekspor_maks_baris' => ['nilai' => 50000, 'tipe' => 'integer', 'label' => 'Baris paling banyak per berkas Excel'],
        'backup_simpan_hari' => ['nilai' => 30, 'tipe' => 'integer', 'label' => 'Backup database disimpan (hari)'],
        'online_ongkir_reguler' => ['nilai' => 18000, 'tipe' => 'integer', 'label' => 'Toko Online: ongkos kirim Reguler (Rp)'],
        'online_ongkir_kargo' => ['nilai' => 35000, 'tipe' => 'integer', 'label' => 'Toko Online: ongkos kirim Kargo (Rp)'],
        'online_batas_bayar_jam' => ['nilai' => 24, 'tipe' => 'integer', 'label' => 'Toko Online: batas waktu transfer (jam)'],
        'online_sisa_ed_hari' => ['nilai' => 30, 'tipe' => 'integer', 'label' => 'Toko Online: sisa masa berlaku paling sedikit (hari)'],
        'online_whatsapp' => ['nilai' => '081215855782', 'tipe' => 'string', 'label' => 'Toko Online: nomor WhatsApp Pusat'],
        'struk_catatan_kaki' => ['nilai' => 'Terima kasih, panen berlimpah!', 'tipe' => 'string', 'label' => 'Catatan kaki struk'],
    ],
];
