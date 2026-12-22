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
  AntreanKirim({
    required this.simpan,
    required this.kirim,
    required this.saatBerhasil,
    required this.saatDitolak,
    this.saatLamaDiproses,
    DateTime Function()? jam,
  }) : _jam = jam ?? DateTime.now;

  static const _nama = 'antrean_kirim';

  final Penyimpanan simpan;
  final KirimFn kirim;
  final void Function(ItemKirim item, HasilKirimTransaksi hasil) saatBerhasil;
  final void Function(ItemKirim item, GalatApi galat) saatDitolak;

  /// Dipanggil SEKALI per penjualan bila server terus menjawab "sedang diproses" lebih dari [batasDiproses].
  /// Penjualan tetap di antrean; kasir diingatkan agar tidak membayar ulang penjualan itu.
  final void Function(ItemKirim item)? saatLamaDiproses;

  /// Aturan tampilan, bukan angka bisnis: lebih lama dari batas waktu PHP/MySQL biasa di server.
  static const batasDiproses = Duration(minutes: 2);

  final DateTime Function() _jam;
  final List<ItemKirim> _daftar = [];
  /// Satu percobaan berjalan per kunci. Pemanggil kedua (kirimSekarang atau detak timer) ikut menunggu hasilnya,
  /// bukan mengirim ulang atau menjawab "menunggu" (B1: toast "Menunggu koneksi…" padahal sudah tersimpan).
  final Map<String, Future<HasilAntrean>> _berjalan = {};
  final Map<String, DateTime> _diprosesSejak = {};
  final Set<String> _sudahDiingatkan = {};
  Timer? _timer;

  int get menunggu => _daftar.length;

  Future<void> muat() async {
    final d = await simpan.baca(_nama);
    if (d is List) _daftar.addAll(d.map((e) => ItemKirim.dariJson((e as Map).cast<String, dynamic>())));
  }

  Future<void> _tulis() => simpan.tulis(_nama, _daftar.map((e) => e.keJson()).toList());

  Future<HasilAntrean> kirimSekarang(ItemKirim item) {
    _daftar.add(item);
    // Kunci dipegang SEBELUM tulis disk, supaya detak timer di tengah tulis menunggu percobaan ini.
    return _berjalan[item.kunci] = () async {
      try {
        await _tulis(); // disimpan SEBELUM dikirim: listrik mati di tengah jalan tidak menghilangkan penjualan
        return await _kirim(item);
      } finally {
        _berjalan.remove(item.kunci);
      }
    }();
  }

  Future<HasilAntrean> _coba(ItemKirim item) =>
      _berjalan[item.kunci] ??= _kirim(item).whenComplete(() {
        _berjalan.remove(item.kunci); // blok, bukan panah: whenComplete menunggu Future yang dikembalikan
      });

  Future<HasilAntrean> _kirim(ItemKirim item) async {
    try {
      final hasil = await kirim(item.isi, item.kunci);
      _daftar.remove(item);
      _lupakan(item.kunci);
      await _tulis();
      saatBerhasil(item, hasil);
      return HasilAntrean.tersimpan;
    } on GalatApi catch (e) {
      if (e.terputus || (e.status ?? 0) >= 500 || e.status == 429) return HasilAntrean.menunggu;
      if (e.sedangDiproses) {
        // Kiriman sebelumnya dengan kunci ini masih berjalan di server (mis. melewati batas tunggu 20 detik).
        // JANGAN dipindah ke tahanan: penjualan itu bisa saja tersimpan. Coba lagi nanti dengan kunci yang sama;
        // begitu selesai, server mengembalikan respons tersimpan (Idempotent-Replay) dan struk tercetak sekali.
        final sejak = _diprosesSejak.putIfAbsent(item.kunci, _jam);
        if (_jam().difference(sejak) >= batasDiproses && _sudahDiingatkan.add(item.kunci)) saatLamaDiproses?.call(item);
        return HasilAntrean.menunggu;
      }
      _daftar.remove(item);
      _lupakan(item.kunci);
      await _tulis();
      saatDitolak(item, e);
      return HasilAntrean.ditolak;
    }
  }

  void _lupakan(String kunci) {
    _diprosesSejak.remove(kunci);
    _sudahDiingatkan.remove(kunci);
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
