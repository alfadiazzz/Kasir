import 'package:tani99_core/tani99_core.dart';

import 'jumlah.dart';

class BarisKeranjang {
  BarisKeranjang({required this.produk, required this.satuan, required this.jumlahMilli, required this.harga, this.berubah = false});

  final ProdukKatalog produk;
  SatuanKatalog satuan;
  int jumlahMilli;
  int harga;

  /// Harga baru saja berubah (ganti pelanggan / harga server): baris berkedip sekali.
  bool berubah;

  String get jumlah => dariMilli(jumlahMilli);

  /// Dibulatkan ke rupiah terdekat, setengah ke atas (sama dengan server).
  int get subtotal => (jumlahMilli * harga + 500) ~/ 1000;
}

class Keranjang {
  final List<BarisKeranjang> baris = [];
  Pelanggan? pelanggan;

  String get tingkat => pelanggan?.tingkat ?? 'eceran';
  int get total => baris.fold(0, (a, b) => a + b.subtotal);
  int get jumlahItem => baris.length;
  bool get kosong => baris.isEmpty;

  int _harga(SatuanKatalog s) => (s.harga[tingkat] ?? s.harga['eceran'])?.harga ?? 0;

  void tambah(ProdukKatalog p, SatuanKatalog s, {int milli = 1000}) {
    for (final b in baris) {
      if (b.satuan.id == s.id) {
        b.jumlahMilli += milli;
        return;
      }
    }
    baris.add(BarisKeranjang(produk: p, satuan: s, jumlahMilli: milli, harga: _harga(s)));
  }

  void ubahJumlah(int i, int milli) => milli <= 0 ? hapus(i) : baris[i].jumlahMilli = milli;

  void geser(int i, int deltaMilli) => ubahJumlah(i, baris[i].jumlahMilli + deltaMilli);

  void gantiSatuan(int i) {
    final b = baris[i];
    final daftar = b.produk.satuan;
    if (daftar.length < 2) return;
    final baru = daftar[(daftar.indexWhere((s) => s.id == b.satuan.id) + 1) % daftar.length];
    b.satuan = baru;
    final h = _harga(baru);
    b.berubah = h != b.harga;
    b.harga = h;
  }

  void hapus(int i) => baris.removeAt(i);
  void kosongkan() => baris.clear();
  void hapusTanda() {
    for (final b in baris) {
      b.berubah = false;
    }
  }

  void gantiPelanggan(Pelanggan? p) {
    pelanggan = p;
    for (final b in baris) {
      final h = _harga(b.satuan);
      b.berubah = h != b.harga;
      b.harga = h;
    }
  }

  /// Daftar `data.harga` dari galat 409 server.
  void terapkanHargaServer(List<dynamic> daftar) {
    for (final e in daftar) {
      final m = (e as Map).cast<String, dynamic>();
      for (final b in baris.where((b) => b.satuan.id == m['satuan_produk_id'])) {
        b.berubah = b.harga != m['harga_satuan'];
        b.harga = m['harga_satuan'] as int;
      }
    }
  }

  /// Peringatan di bawah nama barang: stok kurang (gabungan semua satuan produk yang sama) atau ED dekat.
  String? peringatan(int i, {required DateTime hariIni, required int edHari}) {
    final b = baris[i];
    var diminta = 0; // dalam satuan dasar, per seribu
    for (final x in baris.where((x) => x.produk.id == b.produk.id)) {
      diminta += x.jumlahMilli * milli(x.satuan.faktor) ~/ 1000;
    }
    if (diminta > milli(b.produk.bisaDijual)) {
      return b.produk.adaJatahCabang
          ? '${FormatTani.jumlah(b.produk.jatahCabang)} untuk cabang, bisa dijual ${FormatTani.jumlah(b.produk.bisaDijual)}'
          : 'Stok tinggal ${FormatTani.jumlah(b.produk.stok)}';
    }
    final ed = b.produk.edTerdekat;
    if (ed != null) {
      final t = DateTime.parse(ed);
      final sisa = DateTime(t.year, t.month, t.day).difference(DateTime(hariIni.year, hariIni.month, hariIni.day)).inDays;
      if (sisa <= edHari) return 'ED ${t.day.toString().padLeft(2, '0')}-${t.month.toString().padLeft(2, '0')}-${t.year}';
    }
    return null;
  }

  List<Map<String, dynamic>> keJsonBaris() => [
        for (final b in baris) {'satuan_produk_id': b.satuan.id, 'jumlah': b.jumlah, 'harga_satuan': b.harga},
      ];

  Map<String, dynamic> keJson() => {
        'pelanggan': pelanggan == null ? null : {
                'id': pelanggan!.id, 'nama': pelanggan!.nama, 'tingkat': pelanggan!.tingkat, 'no_hp': pelanggan!.noHp,
                'batas_bon': pelanggan!.batasBon, 'sisa_bon': pelanggan!.sisaBon, 'saldo_poin': pelanggan!.saldoPoin,
              },
        'baris': [for (final b in baris) {'satuan_id': b.satuan.id, 'milli': b.jumlahMilli, 'harga': b.harga}],
      };

  /// Baris yang satuannya sudah tidak ada di katalog dibuang.
  static Keranjang dariJson(Map<String, dynamic> j, {required (ProdukKatalog, SatuanKatalog)? Function(int satuanId) cariSatuan, Pelanggan? pelanggan}) {
    final k = Keranjang()..pelanggan = pelanggan;
    for (final e in (j['baris'] as List)) {
      final m = (e as Map).cast<String, dynamic>();
      final h = cariSatuan(m['satuan_id'] as int);
      if (h == null) continue;
      k.baris.add(BarisKeranjang(produk: h.$1, satuan: h.$2, jumlahMilli: m['milli'] as int, harga: m['harga'] as int));
    }
    return k;
  }

  static Pelanggan? pelangganDariJson(Map<String, dynamic> j) {
    final p = j['pelanggan'];
    if (p is! Map) return null;
    return Pelanggan(id: p['id'] as int, nama: p['nama'] as String, tingkat: p['tingkat'] as String, noHp: p['no_hp'] as String?);
  }
}
