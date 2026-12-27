import 'package:tani99_core/tani99_core.dart';

import 'katalog_lokal.dart';
import 'penyimpanan.dart';

typedef AmbilHalaman = Future<HalamanKatalog> Function({String? sejak, int? setelah, int batas});

/// Menyinkronkan katalog server → [KatalogLokal] + disk. Halaman berkursor (server membatasi memori).
class SinkronKatalog {
  SinkronKatalog({required this.katalog, required this.simpan, required this.ambil});

  static const _nama = 'katalog';

  final KatalogLokal katalog;
  final Penyimpanan simpan;
  final AmbilHalaman ambil;

  /// `waktu_server` halaman pertama sinkron terakhir.
  String? sejak;
  DateTime? _segarkanPada;

  bool get adaData => sejak != null;

  Future<void> muatDariDisk() async {
    final d = await simpan.baca(_nama);
    if (d is! Map) return;
    katalog.ganti((d['produk'] as List).map((e) => ProdukKatalog.dariJson((e as Map).cast<String, dynamic>())));
    katalog.gantiJatah(HalamanKatalog.petaJatah(d['jatah_cabang']));
    sejak = d['sejak'] as String?;
    final sp = d['segarkan_pada'] as String?;
    _segarkanPada = sp == null ? null : DateTime.parse(sp);
  }

  /// Harga cabang yang berlaku/berakhir membuat harga berubah tanpa mengubah baris produk: ulangi penuh.
  bool perluPenuh(DateTime sekarang) => sejak == null || (_segarkanPada != null && !sekarang.isBefore(_segarkanPada!));

  Future<void> jalankan({DateTime? sekarang}) async {
    if (perluPenuh(sekarang ?? DateTime.now())) {
      await _penuh();
      return;
    }
    final hasil = await _ambilSemua(sejak);
    final h = hasil.$1;
    katalog.tambahAtauUbah(hasil.$2);
    katalog.hapus(h.dihapus);
    if (katalog.jumlah != h.jumlahProduk || katalog.jumlahSatuan != h.jumlahSatuan) {
      await _penuh(); // ada penghapusan permanen yang tidak terlihat dari `dihapus`
      return;
    }
    await _simpan(h);
  }

  Future<void> _penuh() async {
    final hasil = await _ambilSemua(null);
    katalog.ganti(hasil.$2);
    await _simpan(hasil.$1);
  }

  Future<(HalamanKatalog, List<ProdukKatalog>)> _ambilSemua(String? dari) async {
    HalamanKatalog? pertama;
    final produk = <ProdukKatalog>[];
    int? kursor;
    do {
      final h = await ambil(sejak: dari, setelah: kursor);
      pertama ??= h;
      produk.addAll(h.produk);
      kursor = h.lanjut;
    } while (kursor != null);
    return (pertama, produk);
  }

  Future<void> _simpan(HalamanKatalog pertama) async {
    sejak = pertama.waktuServer;
    katalog.gantiJatah(pertama.jatahCabang);
    _segarkanPada = pertama.segarkanPada == null ? null : DateTime.parse(pertama.segarkanPada!);
    await simpan.tulis(_nama, {
      'sejak': sejak,
      'segarkan_pada': pertama.segarkanPada,
      'jatah_cabang': katalog.jatah.map((id, j) => MapEntry('$id', j)),
      'produk': katalog.semua.map((p) => p.keJson()).toList(),
    });
  }
}
