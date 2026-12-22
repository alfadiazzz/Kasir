import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';

Object? _d(String nama) => (jsonDecode(File('test/fixture/$nama.json').readAsStringSync()) as Map)['data'];
Map<String, dynamic> _peta(String nama) => (_d(nama)! as Map).cast<String, dynamic>();

void main() {
  test('sesi dan barang opname terbaca, tanpa stok tercatat', () {
    final s = SesiOpname.dariJson(_peta('opname_aktif'));
    expect((s.dihitung, s.total, s.terakhir.single.tanggal.first.baik), (1, 30, '5.000'));
    expect(BarangOpname.dariJson(_peta('opname_barang')).hitunganLama, isNull);
    expect(BarangOpname.dariJson(_peta('opname_barang_dihitung')).hitunganLama, hasLength(2));
    for (final f in ['opname_aktif', 'opname_barang', 'opname_barang_dihitung', 'opname_belum']) {
      expect(jsonEncode(_d(f)), isNot(contains('sistem')), reason: f);
    }
  });

  test('nilai selisih: staf tidak menerima, Owner modal, Admin eceran', () {
    final (staf, owner, admin) = (RingkasanSelisih.dariJson(_peta('opname_selisih_staf')), RingkasanSelisih.dariJson(_peta('opname_selisih_owner')), RingkasanSelisih.dariJson(_peta('opname_selisih_admin')));
    expect((staf.nilai, staf.dasarNilai, owner.dasarNilai, admin.dasarNilai), (null, null, 'harga modal', 'harga eceran'));
    expect(owner.nilai, isNot(admin.nilai));
  });

  test('laporan selisih opname memakai bentuk laporan yang sama', () {
    final l = Laporan.dariJson(_peta('laporan_opname'));
    expect(l.tabel.map((t) => t.kunci), ['bulanan', 'alasan', 'barang']);
    expect(l.ringkasan, hasLength(3));
  });

  test('alasan yang ditawarkan mengikuti arah selisih, kondisi, dan tanggal', () {
    SelisihTanggal s(String selisih, {String kondisi = 'baik', String? ed}) => SelisihTanggal(id: 1, kondisi: kondisi, sistem: '5', fisik: '5', selisih: selisih, kedaluwarsa: ed);
    final hari = DateTime(2026, 12, 23, 10);
    expect(s('2.000').alasanBoleh(hari), ['rusak', 'salah_hitung', 'lainnya']);
    expect(s('-2.000', ed: '2026-12-23').alasanBoleh(hari), isNot(contains('dimusnahkan')));
    expect(s('-2.000', ed: '2026-12-22').alasanBoleh(hari), contains('dimusnahkan'));
    expect(s('-2.000', kondisi: 'rusak').alasanBoleh(hari), contains('dimusnahkan'));
  });

  test('ED yang bukan akhir bulan menampilkan harinya', () {
    expect([teksEdHari('2027-06-30'), teksEdHari('2027-07-10'), teksEdHari(null)], ['ED 06/2027', 'ED 10/07/2027', 'tanpa ED']);
  });
}
