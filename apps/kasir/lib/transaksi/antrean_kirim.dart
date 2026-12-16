import 'dart:async';

import 'package:tani99_core/tani99_core.dart';

import '../data/penyimpanan.dart';

/// Satu penjualan yang menunggu disimpan server. `kunci` (Idempotency-Key) TETAP sama di semua percobaan,
/// jadi pengiriman ulang tidak pernah menggandakan transaksi.
class ItemKirim {
  ItemKirim({required this.kunci, required this.isi, required this.keranjang});

  factory ItemKirim.dariJson(Map<String, dynamic> j) => ItemKirim(
        kunci: j['kunci'] as String,
        isi: (j['isi'] as Map).cast<String, dynamic>(),
        keranjang: (j['keranjang'] as Map).cast<String, dynamic>(),
      );

  final String kunci;
  final Map<String, dynamic> isi;

  /// Salinan keranjang untuk dikembalikan ke operator kalau server menolak.
  final Map<String, dynamic> keranjang;

  Map<String, dynamic> keJson() => {'kunci': kunci, 'isi': isi, 'keranjang': keranjang};
}

enum HasilAntrean { tersimpan, menunggu, ditolak }

typedef KirimFn = Future<HasilKirimTransaksi> Function(Map<String, dynamic> isi, String kunci);

/// Antrean penjualan (B3): Bayar tetap bisa ditekan saat offline; struk & laci baru bekerja setelah server menyimpan.
class AntreanKirim {
  AntreanKirim({required this.simpan, required this.kirim, required this.saatBerhasil, required this.saatDitolak});

  static const _nama = 'antrean_kirim';

  final Penyimpanan simpan;
  final KirimFn kirim;
  final void Function(ItemKirim item, HasilKirimTransaksi hasil) saatBerhasil;
  final void Function(ItemKirim item, GalatApi galat) saatDitolak;

  final List<ItemKirim> _daftar = [];
  final Set<String> _sibuk = {};
  Timer? _timer;

  int get menunggu => _daftar.length;

  Future<void> muat() async {
    final d = await simpan.baca(_nama);
    if (d is List) _daftar.addAll(d.map((e) => ItemKirim.dariJson((e as Map).cast<String, dynamic>())));
  }

  Future<void> _tulis() => simpan.tulis(_nama, _daftar.map((e) => e.keJson()).toList());

  Future<HasilAntrean> kirimSekarang(ItemKirim item) async {
    _daftar.add(item);
    await _tulis(); // disimpan SEBELUM dikirim: listrik mati di tengah jalan tidak menghilangkan penjualan
    return _coba(item);
  }

  Future<HasilAntrean> _coba(ItemKirim item) async {
    if (!_sibuk.add(item.kunci)) return HasilAntrean.menunggu;
    try {
      final hasil = await kirim(item.isi, item.kunci);
      _daftar.remove(item);
      await _tulis();
      saatBerhasil(item, hasil);
      return HasilAntrean.tersimpan;
    } on GalatApi catch (e) {
      if (e.terputus || (e.status ?? 0) >= 500 || e.status == 429) return HasilAntrean.menunggu;
      _daftar.remove(item);
      await _tulis();
      saatDitolak(item, e);
      return HasilAntrean.ditolak;
    } finally {
      _sibuk.remove(item.kunci);
    }
  }

  Future<void> prosesSekali() async {
    for (final item in List.of(_daftar)) {
      await _coba(item);
    }
  }

  void mulaiBerkala({Duration jeda = const Duration(seconds: 5)}) {
    _timer?.cancel();
    _timer = Timer.periodic(jeda, (_) => prosesSekali());
  }

  void berhenti() => _timer?.cancel();
}
