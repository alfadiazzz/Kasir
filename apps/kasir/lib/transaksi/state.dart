import 'dart:async';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/legacy.dart';
import 'package:flutter/services.dart';
import 'package:tani99_core/tani99_core.dart';

import '../data/katalog_lokal.dart';
import '../data/penyimpanan.dart';
import '../data/sinkron_katalog.dart';
import '../struk/escpos.dart';
import '../struk/layanan_struk.dart';
import '../struk/layanan_struk_escpos.dart';
import '../struk/setelan_perangkat.dart';
import 'antrean_kirim.dart';
import 'keranjang.dart';

final penyimpananProvider = Provider<Penyimpanan>((ref) => PenyimpananBerkas());
/// Pengaturan toko dari server (nama di struk, tombol cepat, ambang ED…). Disalin ke disk supaya tetap ada saat offline.
final pengaturanServerProvider = FutureProvider<Map<String, String>>((ref) async {
  final simpan = ref.watch(penyimpananProvider);
  try {
    final p = await ref.watch(apiKasirProvider).pengaturan();
    await simpan.tulis('pengaturan_server', p);
    return p;
  } on GalatApi {
    final d = await simpan.baca('pengaturan_server');
    return d is Map ? d.map((k, v) => MapEntry(k.toString(), v.toString())) : <String, String>{};
  }
});

final layananStrukProvider = Provider<LayananStruk>((ref) {
  if (!Platform.isWindows) return LayananStrukKosong();
  return LayananStrukEscPos(
    bacaSetelan: () => ref.read(setelanPerangkatProvider),
    bacaToko: () {
      final p = ref.read(pengaturanServerProvider).value ?? const {};
      return StrukEscPos(
        namaToko: p['toko_nama'] ?? 'TANI 99',
        tagline: p['toko_tagline'] ?? 'Pestisida & Alat Pertanian',
        catatanKaki: p['struk_catatan_kaki'] ?? 'Terima kasih, panen berlimpah!',
        returMaksHari: int.tryParse(p['retur_maks_hari'] ?? '') ?? 7,
      );
    },
  );
});
final katalogProvider = Provider<KatalogLokal>((ref) => KatalogLokal());

final sinkronProvider = Provider<SinkronKatalog>((ref) {
  final api = ref.watch(apiKasirProvider);
  return SinkronKatalog(
    katalog: ref.watch(katalogProvider),
    simpan: ref.watch(penyimpananProvider),
    ambil: ({sejak, setelah, batas = 1000}) => api.halamanKatalog(sejak: sejak, setelah: setelah, batas: batas),
  );
});

/// Sesi kas komputer ini (null di `aktif` = belum buka kas hari ini).
final kasProvider = FutureProvider<KasAktif>((ref) => ref.watch(apiKasirProvider).kasAktif());

/// autoDispose (B3): tab ini dibuang saat ditinggal, jadi setiap kali dibuka daftar diambil ulang dari server
/// dan penjualan yang baru tersimpan ikut muncul.
final transaksiHariIniProvider = FutureProvider.autoDispose<List<Transaksi>>((ref) => ref.watch(apiKasirProvider).daftarTransaksi());

/// Transaksi terakhir yang tersimpan di komputer ini (untuk F8 cetak ulang).
final transaksiTerakhirProvider = StateProvider<Transaksi?>((ref) => null);

/// Pesan kejadian latar belakang (transaksi antrean tersimpan / ditolak) untuk ditampilkan di layar aktif.
class KejadianKasir {
  KejadianKasir(this.pesan, {this.galat = false});

  final String pesan;
  final bool galat;
}

final kejadianProvider = StateProvider<KejadianKasir?>((ref) => null);

/// Penjualan yang ditolak server setelah sempat antre (mis. stok habis) dikembalikan sebagai tahanan.
class Tahanan {
  Tahanan({required this.nama, required this.waktu, required this.keranjang});

  factory Tahanan.dariJson(Map<String, dynamic> j) =>
      Tahanan(nama: j['nama'] as String, waktu: DateTime.parse(j['waktu'] as String), keranjang: (j['keranjang'] as Map).cast<String, dynamic>());

  final String nama;
  final DateTime waktu;
  final Map<String, dynamic> keranjang;

  Map<String, dynamic> keJson() => {'nama': nama, 'waktu': waktu.toIso8601String(), 'keranjang': keranjang};
}

class TahananNotifier extends Notifier<List<Tahanan>> {
  static const _nama = 'tahanan';

  @override
  List<Tahanan> build() {
    ref.read(penyimpananProvider).baca(_nama).then((d) {
      if (d is List) state = d.map((e) => Tahanan.dariJson((e as Map).cast<String, dynamic>())).toList();
    });
    return const [];
  }

  Future<void> _simpan() => ref.read(penyimpananProvider).tulis(_nama, state.map((t) => t.keJson()).toList());

  Future<void> tambah(Tahanan t) async {
    state = [...state, t];
    await _simpan();
  }

  Future<void> hapus(Tahanan t) async {
    state = state.where((x) => x != t).toList();
    await _simpan();
  }
}

final tahananProvider = NotifierProvider<TahananNotifier, List<Tahanan>>(TahananNotifier.new);

class KeranjangNotifier extends Notifier<Keranjang> {
  static const _nama = 'keranjang';

  @override
  Keranjang build() {
    _pulihkan();
    return Keranjang();
  }

  Future<void> _pulihkan() async {
    final d = await ref.read(penyimpananProvider).baca(_nama);
    if (d is! Map || !state.kosong) return;
    final j = d.cast<String, dynamic>();
    final katalog = ref.read(katalogProvider);
    state = Keranjang.dariJson(j, pelanggan: Keranjang.pelangganDariJson(j), cariSatuan: (id) {
      final h = katalog.cariSatuan(id);
      return h == null ? null : (h.produk, h.satuan);
    });
  }

  /// Ubah keranjang lalu simpan ke disk (keranjang aktif bertahan kalau aplikasi tertutup).
  void ubah(void Function(Keranjang k) f) {
    final k = state;
    f(k);
    state = Keranjang()
      ..baris.addAll(k.baris)
      ..pelanggan = k.pelanggan;
    ref.read(penyimpananProvider).tulis(_nama, k.keJson());
  }

  /// Ganti seluruh isi (mis. membuka tahanan atau mengembalikan penjualan yang ditolak).
  void ganti(Keranjang baru) => ubah((k) {
        k.baris
          ..clear()
          ..addAll(baru.baris);
        k.pelanggan = baru.pelanggan;
      });
}

final keranjangProvider = NotifierProvider<KeranjangNotifier, Keranjang>(KeranjangNotifier.new);

/// Antrean kirim + pemuat awal. Dipakai [LayarTransaksi]; di-dispose bersama ProviderScope.
final antreanProvider = Provider<AntreanKirim>((ref) {
  final api = ref.watch(apiKasirProvider);
  final katalog = ref.watch(katalogProvider);
  late final AntreanKirim a;
  a = AntreanKirim(
    simpan: ref.watch(penyimpananProvider),
    kirim: (isi, kunci) => api.kirimTransaksi(isi, kunci: kunci),
    saatBerhasil: (item, hasil) {
      katalog.perbaruiStok(hasil.stokTerbaru);
      ref.read(transaksiTerakhirProvider.notifier).state = hasil.transaksi;
      final tunai = hasil.transaksi.pembayaran.any((p) => p.metode == 'tunai');
      ref.read(layananStrukProvider).cetak(hasil.transaksi, bukaLaci: tunai).catchError((Object e) {
        ref.read(kejadianProvider.notifier).state = KejadianKasir('Transaksi tersimpan, tetapi struk gagal dicetak: $e', galat: true);
      });
      final t = hasil.transaksi;
      ref.read(kejadianProvider.notifier).state = KejadianKasir([
        'Transaksi ${t.nomor} tersimpan',
        if (t.kembalian > 0) 'Kembalian ${FormatTani.rupiah(t.kembalian)}',
        if (t.bon > 0) 'Bon ${FormatTani.rupiah(t.bon)}',
        if (t.poin > 0) '+${t.poin} poin',
      ].join(' · '));
      ref.invalidate(kasProvider);
      ref.invalidate(transaksiHariIniProvider); // B3: antrean bisa tersimpan saat tab Kas terbuka
    },
    saatDitolak: (item, galat) {
      // Kembalikan penjualan ke daftar tahanan supaya tidak hilang; kasir memperbaiki lalu membayar ulang.
      final k = item.keranjang;
      ref.read(tahananProvider.notifier).tambah(Tahanan(nama: 'Ditolak server: ${galat.pesan}', waktu: DateTime.now(), keranjang: k));
      ref.read(kejadianProvider.notifier).state = KejadianKasir('Transaksi ditolak server: ${galat.pesan} (disimpan di tahanan, Shift+F6)', galat: true);
    },
    saatLamaDiproses: (item) {
      ref.read(kejadianProvider.notifier).state = KejadianKasir(
          'Server masih memproses satu transaksi lebih dari 2 menit. Jangan bayar ulang penjualan itu: antrean terus mencoba dan struk tercetak begitu tersimpan. Bila tetap tertunda, hubungi Admin.',
          galat: true);
    },
  );
  ref.onDispose(a.berhenti);
  return a;
});

/// Bunyi bip (§2.7). Dimatikan lewat setelan perangkat (langkah 12).
final bunyiAktifProvider = StateProvider<bool>((ref) => true);

void bunyi(WidgetRef ref, {required bool berhasil}) {
  if (!ref.read(bunyiAktifProvider)) return;
  SystemSound.play(SystemSoundType.alert);
  if (!berhasil) Future<void>.delayed(const Duration(milliseconds: 180), () => SystemSound.play(SystemSoundType.alert));
}
