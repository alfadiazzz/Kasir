import 'package:tani99_core/tani99_core.dart';

class HasilCari {
  const HasilCari(this.produk, this.satuan);

  final ProdukKatalog produk;
  final SatuanKatalog satuan;
}

/// Katalog di memori dengan indeks: scan = satu pencarian peta, tanpa jaringan.
class KatalogLokal {
  final Map<int, ProdukKatalog> _produk = {};
  final Map<String, HasilCari> _barcode = {};
  final Map<int, HasilCari> _satuan = {};
  final Map<int, String> _teks = {}; // id produk → "nama merek kode" huruf kecil

  Map<int, String> _jatah = const {}; // id produk → jatah cabang, hanya di Toko Pusat

  Map<int, String> get jatah => _jatah;
  int get jumlah => _produk.length;
  int get jumlahSatuan => _produk.values.fold(0, (a, p) => a + p.satuan.length);
  Iterable<ProdukKatalog> get semua => _produk.values;

  ProdukKatalog? produk(int id) => _produk[id];

  void ganti(Iterable<ProdukKatalog> daftar) {
    _produk.clear();
    _barcode.clear();
    _satuan.clear();
    _teks.clear();
    tambahAtauUbah(daftar);
  }

  void tambahAtauUbah(Iterable<ProdukKatalog> daftar) {
    for (final asli in daftar) {
      final p = asli.denganJatah(_jatah[asli.id] ?? '0');
      hapus([p.id]);
      _produk[p.id] = p;
      _teks[p.id] = '${p.nama} ${p.merek ?? ''} ${p.kode}'.toLowerCase();
      for (final s in p.satuan) {
        _satuan[s.id] = HasilCari(p, s);
        if (s.barcode != null) _barcode[s.barcode!] = HasilCari(p, s);
        if (s.adalahDasar && p.kodeInternal != null) _barcode[p.kodeInternal!] = HasilCari(p, s);
      }
    }
  }

  /// Peta lengkap dari server: yang tidak disebut berarti jatahnya sudah habis atau dilepas.
  void gantiJatah(Map<int, String> baru) {
    final berubah = {..._jatah.keys, ...baru.keys}.where((id) => _jatah[id] != baru[id]).toList();
    _jatah = baru;
    tambahAtauUbah([for (final id in berubah) ?_produk[id]]);
  }

  void hapus(Iterable<int> ids) {
    for (final id in ids) {
      final lama = _produk.remove(id);
      if (lama == null) continue;
      _teks.remove(id);
      _barcode.removeWhere((_, h) => h.produk.id == id);
      _satuan.removeWhere((_, h) => h.produk.id == id);
    }
  }

  /// Stok terbaru dari respons transaksi (produk_id → stok).
  void perbaruiStok(Map<String, String> stok) {
    stok.forEach((id, nilai) {
      final p = _produk[int.parse(id)];
      if (p != null) _produk[p.id] = p.denganStok(nilai);
    });
    // Indeks barcode menunjuk objek lama; sambungkan ulang ke produk yang diperbarui.
    for (final id in stok.keys.map(int.parse)) {
      final p = _produk[id];
      if (p != null) tambahAtauUbah([p]);
    }
  }

  /// Untuk memulihkan keranjang yang tersimpan.
  HasilCari? cariSatuan(int id) {
    final h = _satuan[id];
    return h == null ? null : HasilCari(_produk[h.produk.id] ?? h.produk, h.satuan);
  }

  HasilCari? cariBarcode(String kode) {
    final h = _barcode[kode.trim()];
    return h == null ? null : HasilCari(_produk[h.produk.id] ?? h.produk, h.satuan);
  }

  /// Semua kata harus ada (urutan bebas). Yang namanya diawali kata pertama didahulukan. Maks [batas].
  List<ProdukKatalog> cariNama(String teks, {int batas = 8}) {
    final kata = teks.toLowerCase().split(RegExp(r'\s+')).where((k) => k.isNotEmpty).toList();
    if (kata.isEmpty) return const [];
    final awal = <ProdukKatalog>[];
    final lain = <ProdukKatalog>[];
    for (final e in _teks.entries) {
      if (!kata.every(e.value.contains)) continue;
      final p = _produk[e.key]!;
      (p.nama.toLowerCase().startsWith(kata.first) || p.kode.toLowerCase() == kata.first ? awal : lain).add(p);
      if (awal.length >= batas) break;
    }
    return [...awal, ...lain].take(batas).toList();
  }
}
