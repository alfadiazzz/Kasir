import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/transaksi/jumlah.dart';
import 'package:tani99_kasir/transaksi/keranjang.dart';
import 'package:tani99_kasir/transaksi/pembayaran.dart';

SatuanKatalog _s(int id, String nama, String faktor, int eceran, int langganan, int grosir, {bool dasar = false}) => SatuanKatalog(
      id: id, nama: nama, faktor: faktor, adalahDasar: dasar,
      harga: {
        'eceran': HargaKatalog(harga: eceran, sumber: 'dasar'),
        'langganan': HargaKatalog(harga: langganan, sumber: 'dasar'),
        'grosir': HargaKatalog(harga: grosir, sumber: 'dasar'),
      },
    );

final _decis = ProdukKatalog(id: 1, kode: 'DEC', nama: 'Decis', dijualCurah: false, punyaKedaluwarsa: true, stok: '5.000', edTerdekat: '2026-12-30', satuan: [
  _s(10, 'botol', '1.000', 38000, 36500, 36000, dasar: true),
  _s(11, 'dus', '40.000', 1480000, 1480000, 1440000),
]);
final _urea = ProdukKatalog(id: 2, kode: 'UREA', nama: 'Urea', dijualCurah: true, punyaKedaluwarsa: false, stok: '100.000', satuan: [
  _s(20, 'kg', '1.000', 7500, 7400, 7000, dasar: true),
]);

void main() {
  test('jumlah desimal tanpa double', () {
    expect(milli('2.500'), 2500);
    expect(milli('12'), 12000);
    expect(dariMilli(2500), '2.500');
    expect(dariMilli(1000), '1.000');
  });

  test('curah 2,5 × 7.500 = 18.750; pembulatan setengah ke atas', () {
    final k = Keranjang()..tambah(_urea, _urea.satuan[0], milli: 2500);
    expect(k.baris.single.subtotal, 18750);
    final b = BarisKeranjang(produk: _urea, satuan: _urea.satuan[0], jumlahMilli: 333, harga: 1501);
    expect(b.subtotal, 500, reason: '0,333 × 1501 = 499,833 → 500');
    expect(BarisKeranjang(produk: _urea, satuan: _urea.satuan[0], jumlahMilli: 1500, harga: 1001).subtotal, 1502, reason: '1501,5 → 1502');
  });

  test('scan produk+satuan yang sama menambah jumlah; satuan lain jadi baris baru', () {
    final k = Keranjang()
      ..tambah(_decis, _decis.satuan[0])
      ..tambah(_decis, _decis.satuan[0])
      ..tambah(_decis, _decis.satuan[1]);
    expect(k.baris.length, 2);
    expect(k.baris[0].jumlahMilli, 2000);
    expect(k.total, 2 * 38000 + 1480000);
    expect(k.jumlahItem, 2);
  });

  test('ganti pelanggan menyesuaikan harga dan menandai baris yang berubah', () {
    final k = Keranjang()..tambah(_decis, _decis.satuan[0])..tambah(_urea, _urea.satuan[0]);
    k.gantiPelanggan(const Pelanggan(id: 1, nama: 'Pak Darmo', tingkat: 'langganan'));
    expect(k.baris[0].harga, 36500);
    expect(k.baris[1].harga, 7400);
    expect(k.baris.every((b) => b.berubah), isTrue);
    k.hapusTanda();
    k.gantiPelanggan(null);
    expect(k.baris[0].harga, 38000);
    k.hapusTanda();
    k.gantiPelanggan(null);
    expect(k.baris.any((b) => b.berubah), isFalse, reason: 'tidak ada perubahan harga → tidak berkedip');
  });

  test('geser jumlah, hapus saat nol, ganti satuan', () {
    final k = Keranjang()..tambah(_decis, _decis.satuan[0]);
    k.geser(0, 1000);
    expect(k.baris[0].jumlahMilli, 2000);
    k.gantiSatuan(0);
    expect(k.baris[0].satuan.nama, 'dus');
    k.gantiSatuan(0);
    expect(k.baris[0].satuan.nama, 'botol');
    k.geser(0, -2000);
    expect(k.baris, isEmpty);
  });

  test('peringatan: stok dihitung gabungan satuan; ED dekat', () {
    final k = Keranjang()..tambah(_decis, _decis.satuan[0], milli: 3000)..tambah(_decis, _decis.satuan[1]);
    // 3 botol + 1 dus (40 botol) = 43 > stok 5
    expect(k.peringatan(0, hariIni: DateTime(2026, 12, 17), edHari: 30), contains('Stok tinggal 5'));
    final ok = Keranjang()..tambah(_decis, _decis.satuan[0]);
    expect(ok.peringatan(0, hariIni: DateTime(2026, 12, 17), edHari: 30), contains('ED 30-12-2026'));
    expect(ok.peringatan(0, hariIni: DateTime(2026, 10, 1), edHari: 30), isNull);
  });

  test('simpan dan pulihkan lewat json', () {
    final k = Keranjang()..tambah(_urea, _urea.satuan[0], milli: 2500)..pelanggan = const Pelanggan(id: 3, nama: 'X', tingkat: 'grosir');
    final j = k.keJson();
    final pulih = Keranjang.dariJson(j, cariSatuan: (id) => id == 20 ? (_urea, _urea.satuan[0]) : null, pelanggan: k.pelanggan);
    expect(pulih.baris.single.jumlahMilli, 2500);
    expect(pulih.baris.single.harga, k.baris.single.harga);
  });

  test('harga server (409) memperbarui baris dan menandainya', () {
    final k = Keranjang()..tambah(_decis, _decis.satuan[0]);
    k.terapkanHargaServer([
      {'satuan_produk_id': 10, 'harga_satuan': 39000, 'sumber_harga': 'cabang'},
    ]);
    expect(k.baris[0].harga, 39000);
    expect(k.baris[0].berubah, isTrue);
  });

  group('pembayaran', () {
    test('tunai: kembalian dan uang pas', () {
      final r = RencanaBayar(total: 186750)..tunai = 200000;
      expect(r.kembalian, 13250);
      expect(r.bisaSelesai, isTrue);
      r.tunai = 150000;
      expect(r.bisaSelesai, isFalse);
      expect(r.kurang, 36750);
    });

    test('transfer harus dikonfirmasi dan memilih rekening', () {
      final r = RencanaBayar(total: 100000)..transfer = 100000;
      expect(r.bisaSelesai, isFalse);
      r.rekeningId = 1;
      expect(r.bisaSelesai, isFalse);
      r.dikonfirmasi = true;
      expect(r.bisaSelesai, isTrue);
      expect(r.kembalian, 0);
    });

    test('campuran: transfer sebagian, tunai menutup sisanya, kembalian hanya dari tunai', () {
      final r = RencanaBayar(total: 100000)..transfer = 60000..rekeningId = 2..dikonfirmasi = true..tunai = 50000;
      expect(r.sisaTunai, 40000);
      expect(r.kembalian, 10000);
      expect(r.bisaSelesai, isTrue);
      expect(r.keJson(), [
        {'metode': 'transfer', 'jumlah': 60000, 'rekening_id': 2, 'dikonfirmasi': true},
        {'metode': 'tunai', 'uang_diterima': 50000},
      ]);
    });

    test('transfer melebihi total ditolak', () {
      final r = RencanaBayar(total: 100000)..transfer = 120000..rekeningId = 1..dikonfirmasi = true;
      expect(r.bisaSelesai, isFalse);
    });
  });

  test('peringatan jatah cabang di Toko Pusat', () {
    final p = _urea.denganStok('10.000').denganJatah('8.000');
    final k = Keranjang()..tambah(p, p.satuan[0], milli: 2000);
    String? pesan() => k.peringatan(0, hariIni: DateTime(2026, 12, 27), edHari: 30);
    expect(pesan(), isNull);
    k.geser(0, 1000);
    expect(pesan(), '8 untuk cabang, bisa dijual 2');
  });
}
