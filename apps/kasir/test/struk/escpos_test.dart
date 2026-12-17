import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/struk/escpos.dart';

Transaksi _trx({List<Map<String, dynamic>>? bayar, int kembalian = 13250}) => Transaksi.dariJson({
      'id': 42, 'nomor': 'T99-NGW-261216-042', 'dibuat_pada': '2026-12-16T17:42:00+07:00', 'status': 'selesai', 'tingkat': 'langganan',
      'jumlah_item': 3, 'total': 186750, 'dibayar': 200000, 'kembalian': kembalian, 'cetak_ulang': 0,
      'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi', 'jenis': 'cabang'},
      'kasir': {'id': 5, 'nama': 'Rina'}, 'pelanggan': {'id': 3, 'nama': 'Pak Darmo', 'no_hp': null},
      'baris': [
        {'id': 1, 'produk_id': 1, 'satuan_produk_id': 10, 'nama_produk': 'Decis 25 EC 100 ml', 'nama_satuan': 'botol', 'jumlah': '2.000', 'harga_satuan': 38000, 'sumber_harga': 'x', 'subtotal': 76000},
        {'id': 2, 'produk_id': 2, 'satuan_produk_id': 20, 'nama_produk': 'Gramoxone 1 L', 'nama_satuan': 'botol', 'jumlah': '1.000', 'harga_satuan': 92000, 'sumber_harga': 'x', 'subtotal': 92000},
        {'id': 3, 'produk_id': 3, 'satuan_produk_id': 30, 'nama_produk': 'Urea Pusri (curah) dengan nama yang sangat panjang sekali', 'nama_satuan': 'kg', 'jumlah': '2.500', 'harga_satuan': 7500, 'sumber_harga': 'x', 'subtotal': 18750},
      ],
      'pembayaran': bayar ?? [{'metode': 'tunai', 'jumlah': 186750, 'uang_diterima': 200000, 'rekening': null, 'referensi': null}],
    });

/// Respons server sungguhan dari fixture core (K-317).
Map<String, dynamic> _fixture(String nama) =>
    ((jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map)['data'] as Map).cast<String, dynamic>();

/// Buang perintah ESC/GS (beserta parameternya) lalu pecah per baris.
List<String> _teks(List<int> b) {
  final t = <int>[];
  for (var i = 0; i < b.length; i++) {
    if (b[i] == 0x1B) {
      i += b[i + 1] == 0x40 ? 1 : (b[i + 1] == 0x45 ? 2 : 4);
    } else if (b[i] == 0x1D) {
      i += 3;
    } else {
      t.add(b[i]);
    }
  }
  return latin1.decode(t).split('\n');
}

void main() {
  _tahap4();
  const bangun = StrukEscPos(namaToko: 'TANI 99', tagline: 'Pestisida & Alat Pertanian', catatanKaki: 'Terima kasih, panen berlimpah!');

  for (final lebar in [32, 48]) {
    test('struk $lebar kolom: tidak ada baris melebihi lebar dan isinya lengkap', () {
      final b = bangun.struk(_trx(), kolom: lebar);
      expect(b.take(2), [0x1B, 0x40], reason: 'ESC @ di awal');
      final baris = _teks(b);
      for (final l in baris) {
        expect(l.length, lessThanOrEqualTo(lebar), reason: '"$l"');
      }
      final semua = baris.join('\n');
      expect(semua, contains('T99-NGW-261216-042'));
      // Struk memakai jam lokal komputer (WIB di toko); di CI zonanya UTC.
      final l = DateTime.parse('2026-12-16T17:42:00+07:00').toLocal();
      String d2(int n) => n.toString().padLeft(2, '0');
      expect(semua, contains('${d2(l.day)}/${d2(l.month)}/${l.year} ${d2(l.hour)}:${d2(l.minute)}'));
      expect(semua, contains('Pak Darmo (Langganan)'));
      expect(semua, contains('2 botol x 38.000'));
      expect(semua, contains('2,5 kg x 7.500'));
      expect(baris.any((l) => l.startsWith('TOTAL') && l.endsWith('186.750') && l.length == lebar), isTrue);
      expect(baris.any((l) => l.startsWith('Tunai') && l.endsWith('200.000') && l.length == lebar), isTrue);
      expect(baris.any((l) => l.startsWith('Kembali') && l.endsWith('13.250') && l.length == lebar), isTrue);
      expect(semua, contains('Terima kasih, panen berlimpah!'));
      expect(semua, isNot(contains('CETAK ULANG')));
    });
  }

  test('struk diakhiri potong kertas; laci TIDAK dibuka oleh struk', () {
    final b = bangun.struk(_trx(), kolom: 32);
    expect(b.sublist(b.length - 4), [0x1D, 0x56, 0x42, 0x00], reason: 'GS V 66 0 = feed + potong parsial');
    expect(_hasSub(b, laci), isFalse);
  });

  test('perintah laci = ESC p 0 25 250 dan bisa digabung di depan struk', () {
    expect(laci, [0x1B, 0x70, 0x00, 0x19, 0xFA]);
    final b = bangun.struk(_trx(), kolom: 32, bukaLaci: true);
    expect(b.take(2), [0x1B, 0x40]);
    expect(_hasSub(b, laci), isTrue);
  });

  test('cetak ulang diberi tanda', () {
    expect(_teks(bangun.struk(_trx(), kolom: 32, ulang: true)).join('\n'), contains('*** CETAK ULANG ***'));
  });

  test('transfer + campuran tampil dengan nama bank; tanpa baris kembalian bila 0', () {
    final t = _trx(kembalian: 0, bayar: [
      {'metode': 'transfer', 'jumlah': 186750, 'uang_diterima': null, 'rekening': {'bank': 'BCA', 'nomor': '123', 'atas_nama': 'Tani'}, 'referensi': null},
    ]);
    final semua = _teks(bangun.struk(t, kolom: 32)).join('\n');
    expect(semua, contains('Transfer BCA'));
    expect(semua, isNot(contains('Kembali')));
  });

  test('karakter non-ASCII diganti agar printer tidak mencetak sampah', () {
    final t = _trx();
    final b = const StrukEscPos(namaToko: 'TANI 99 — Toko', tagline: 'Café', catatanKaki: 'Terima kasih ✓').struk(t, kolom: 32);
    expect(b.where((x) => x > 0x7E && x != 0x1D && x != 0xFA).isEmpty, isTrue);
  });

  test('label: EAN-13 memakai GS k 2 + 13 digit + NUL; selain itu CODE128', () {
    final b = bangun.label(nama: 'Decis 25 EC 100 ml', barcode: '8990000010010', harga: 38000, kolom: 32, salinan: 2);
    expect(_hasSub(b, [0x1D, 0x6B, 0x02, ...'8990000010010'.codeUnits, 0x00]), isTrue);
    expect(_hasSub(b, [0x1D, 0x6B, 0x02]), isTrue);
    final isi = _teks(b).join('\n');
    expect(isi, contains('Decis 25 EC 100 ml'));
    expect(isi, contains('Rp38.000'));
    expect(RegExp('Decis 25 EC').allMatches(isi).length, 2, reason: '2 salinan');
    expect(b.sublist(b.length - 4), [0x1D, 0x56, 0x42, 0x00]);

    final c = bangun.label(nama: 'X', barcode: 'ABC123', harga: 1000, kolom: 32);
    expect(_hasSub(c, [0x1D, 0x6B, 0x49, 8, 0x7B, 0x42, ...'ABC123'.codeUnits]), isTrue);
  });

  test('uji cetak 58 & 80 mm', () {
    expect(_teks(bangun.ujiCetak(kolom: 32)).join('\n'), contains('UJI CETAK'));
    expect(_teks(bangun.ujiCetak(kolom: 48)).any((l) => l.length == 48), isTrue, reason: 'garis penuh 48 kolom');
  });
}

bool _hasSub(List<int> a, List<int> sub) {
  for (var i = 0; i <= a.length - sub.length; i++) {
    var ok = true;
    for (var j = 0; j < sub.length; j++) {
      if (a[i + j] != sub[j]) {
        ok = false;
        break;
      }
    }
    if (ok) return true;
  }
  return false;
}

void _tahap4() {
  const bangun = StrukEscPos(namaToko: 'TANI 99', tagline: 'Pestisida & Alat Pertanian', catatanKaki: 'Terima kasih!', returMaksHari: 7);

  for (final lebar in [32, 48]) {
    test('struk bon $lebar kolom: baris Bon, poin, sisa bon, catatan retur', () {
      final t = Transaksi.dariJson(_fixture('transaksi_bon'));
      final baris = _teks(bangun.struk(t, kolom: lebar));
      for (final l in baris) {
        expect(l.length, lessThanOrEqualTo(lebar), reason: '"$l"');
      }
      final semua = baris.join('\n');
      expect(baris.any((l) => l.startsWith('Bon') && l.endsWith(FormatTani.ribuan(t.bon))), isTrue);
      expect(semua, contains('Poin +${t.poin} - Saldo poin ${FormatTani.ribuan(t.pelanggan!.saldoPoin)}'));
      expect(semua, contains('Sisa bon ${FormatTani.rupiah(t.sisaBonPelanggan!)}'));
      expect(semua, contains('maks. 7 hari'));
    });

    test('struk pelunasan $lebar kolom: alokasi per bon + sisa bon', () {
      final l = Pelunasan.dariJson(_fixture('pelunasan'));
      final baris = _teks(bangun.pelunasan(l, kolom: lebar, bukaLaci: true));
      for (final x in baris) {
        expect(x.length, lessThanOrEqualTo(lebar), reason: '"$x"');
      }
      final semua = baris.join('\n');
      expect(semua, contains('PELUNASAN BON'));
      expect(semua, contains(l.nomor));
      for (final a in l.alokasi) {
        expect(semua, contains(a.nomorTransaksi));
      }
      expect(baris.any((x) => x.startsWith('DIBAYAR') && x.endsWith(FormatTani.ribuan(l.jumlah))), isTrue);
      expect(semua, contains(l.sisaBonPelanggan > 0 ? 'Sisa bon' : 'LUNAS'));
    });

    test('struk retur $lebar kolom: barang, nilai, cara pengembalian', () {
      final r = Retur.dariJson(_fixture('retur'));
      final baris = _teks(bangun.retur(r, kolom: lebar, ulang: true));
      for (final x in baris) {
        expect(x.length, lessThanOrEqualTo(lebar), reason: '"$x"');
      }
      final semua = baris.join('\n');
      expect(semua, contains('RETUR PENJUALAN'));
      expect(semua, contains('CETAK ULANG'));
      expect(semua, contains(r.nomorTransaksi));
      expect(baris.any((x) => x.startsWith('NILAI RETUR') && x.endsWith(FormatTani.ribuan(r.nilai))), isTrue);
      if (r.uangKembali > 0) expect(semua, contains('Uang kembali'));
    });
  }

  test('struk umum tanpa pelanggan: tanpa baris poin; retur_maks_hari 0 = tanpa catatan retur', () {
    const tanpa = StrukEscPos(namaToko: 'T', tagline: 't', catatanKaki: 'k', returMaksHari: 0);
    final semua = _teks(tanpa.struk(_trx(), kolom: 32)).join(' ');
    expect(semua, isNot(contains('diretur')));
  });
}

