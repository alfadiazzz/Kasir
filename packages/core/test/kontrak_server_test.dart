import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';

/// Kontrak JSON terhadap server SUNGGUHAN (bukan data palsu): semua respons GET dibaca model aplikasi.
/// Dilewati bila T99_SERVER tidak diisi. Jalankan dengan server berisi DemoSeeder:
/// T99_SERVER=http://127.0.0.1:8000 T99_TOKEN_KASIR=.. T99_TOKEN_KASIR_PUSAT=.. T99_TOKEN_PDA=.. T99_TOKEN_ADMIN=.. flutter test test/kontrak_server_test.dart
void main() {
  final env = Platform.environment;
  final server = env['T99_SERVER'];
  final lewati = server == null ? 'T99_SERVER belum diisi' : false;

  KlienApi klien(String nama) => KlienApi(
      alamatServer: server ?? 'http://x', token: PenyimpananTokenMemori()..pengguna = env[nama], dio: Dio());

  test('Kasir cabang: katalog, kas, transaksi, pelanggan, rekening, stok, pengajuan, surat jalan', () async {
    final k = ApiKasir(klien('T99_TOKEN_KASIR'));
    final g = ApiGudang(klien('T99_TOKEN_KASIR'));
    final h = await k.halamanKatalog();
    expect(h.produk, isNotEmpty);
    await k.kasAktif();
    final trx = await k.daftarTransaksi();
    if (trx.isNotEmpty) await k.transaksi(trx.first.id);
    await k.daftarPelanggan();
    await k.daftarRekening();
    await k.stokPerBatch(h.produk.first.id);
    await g.cekStok(h.produk.first.id);
    await k.pengajuanSaya();
    await k.pengaturan();
    final sj = await g.daftarSuratJalan();
    for (final s in sj.take(3)) {
      await g.suratJalan(s.id);
    }
    await g.daftarPermintaan();
    await g.ringkasan();
  }, skip: lewati);

  test('PDA gudang pusat: scan, supplier, penerimaan, info stok, lokasi', () async {
    final g = ApiGudang(klien('T99_TOKEN_PDA'));
    final hasil = await g.cariProduk('a');
    expect(hasil, isNotEmpty);
    final kode = hasil.expand((p) => p.satuan).map((s) => s.barcode).whereType<String>().first;
    expect(await g.scan(kode), isNotNull);
    expect(await g.scan('0000000000000'), isNull);
    await g.supplier();
    await g.daftarPenerimaan();
    await g.hampirEd();
    await g.menipis();
    await g.lokasi();
    await g.ringkasan();
    await g.daftarSuratJalan(arah: 'kembali');
    final o = await g.opnameAktif();
    if (o != null && o.status == 'berjalan') {
      final belum = await g.belumOpname(o.id);
      if (belum.isNotEmpty) await g.barangOpname(o.id, belum.first.produkId);
    } else if (o != null) {
      await g.selisihOpname(o.id);
    }
    await g.daftarPermintaan(status: 'menunggu');
  }, skip: lewati);

  test('Kasir Toko Pusat: katalog dengan jatah cabang, permintaan yang menunggu dan detailnya', () async {
    final k = ApiKasir(klien('T99_TOKEN_KASIR_PUSAT'));
    final g = ApiGudang(klien('T99_TOKEN_KASIR_PUSAT'));
    expect((await k.halamanKatalog()).produk, isNotEmpty);
    final menunggu = await g.daftarPermintaan(status: 'menunggu');
    expect(await g.jumlahPermintaanMenunggu(), menunggu.length);
    final p = await g.permintaan(menunggu.first.id);
    expect(p.baris.first.sisaPusat, isNotNull);
    await g.setujuiPermintaan(p.id, [for (final b in p.baris) {'id': b.id, 'jumlah': b.jumlah}]);
    expect((await k.halamanKatalog()).jatahCabang[p.baris.first.produkId], isNotNull);
    await g.kembalikanPermintaan(p.id, catatan: 'uji kontrak');
    expect((await g.permintaan(p.id)).catatanGudang, 'uji kontrak');
  }, skip: env['T99_TOKEN_KASIR_PUSAT'] == null ? 'T99_TOKEN_KASIR_PUSAT belum diisi' : false);

  test('Admin: kas semua cabang, persetujuan, stok minimum', () async {
    final k = ApiKasir(klien('T99_TOKEN_ADMIN'));
    final g = ApiGudang(klien('T99_TOKEN_ADMIN'));
    await k.daftarKas();
    await k.persetujuanMenunggu();
    final lok = await g.lokasi();
    await g.stokMinimum(lok.firstWhere((l) => !l.adalahPusat).id);
    await g.daftarSuratJalan(selisih: true);
    final p = await g.daftarPenerimaan();
    expect(p, isA<List<Penerimaan>>());
  }, skip: lewati);
}
