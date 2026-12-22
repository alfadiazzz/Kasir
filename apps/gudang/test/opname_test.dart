import 'dart:convert';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_gudang/layar/opname.dart';

/// Respons server sungguhan (DemoSeeder).
Object? _fx(String nama) => (jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map)['data'];
Map<String, dynamic> _peta(String nama) => (_fx(nama)! as Map).cast<String, dynamic>();

SesiOpname _sesi([Map<String, dynamic> ubah = const {}]) => SesiOpname.dariJson({..._peta('opname_aktif'), ...ubah});

class _ApiPalsu extends ApiGudang {
  _ApiPalsu(this.sesi) : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  SesiOpname? sesi;
  String barang = 'opname_barang';
  List<BarangBelum> belum = [];
  final galat = <GalatApi>[];
  final hitungan = <(String mode, String kunci, String isi)>[];
  final alasan = <String>[];
  final aksi = <String>[];

  @override
  Future<SesiOpname?> opnameAktif() async => sesi;

  @override
  Future<HasilScan?> scan(String kode) async {
    if (kode != '111') return null;
    final p = ProdukGudang.dariJson({'id': 15, 'nama': 'Ally', 'satuan': [{'id': 25, 'nama': 'bungkus', 'faktor': '1.000'}]});
    return HasilScan(p, p.satuan.single);
  }

  @override
  Future<List<ProdukGudang>> cariProduk(String cari) async => cari == 'ally' ? [(await scan('111'))!.produk] : [];

  @override
  Future<List<(int, String)>> kategori() async => [(3, 'Herbisida')];

  @override
  Future<SesiOpname> mulaiOpname(String cakupan, {int? kategoriId}) async {
    aksi.add('mulai $cakupan $kategoriId');
    return sesi = _sesi();
  }

  @override
  Future<BarangOpname> barangOpname(int id, int produkId) async => BarangOpname.dariJson(_peta(barang));

  @override
  Future<List<BarangBelum>> belumOpname(int id) async => belum;

  @override
  Future<SesiOpname> hitungOpname(int id, {required int produkId, required int penanda, required String mode, required List<HitunganTanggal> tanggal, required String kunci}) async {
    hitungan.add((mode, kunci, tanggal.map((t) => '${t.kedaluwarsa} ${t.baik} ${t.rusak}').join(', ')));
    if (galat.isNotEmpty) throw galat.removeAt(0);
    return sesi!;
  }

  @override
  Future<SesiOpname> opnameTidakAda(int id, {required int produkId, required int penanda}) async {
    aksi.add('tidak ada $produkId $penanda');
    belum = belum.where((b) => b.produkId != produkId).toList();
    return sesi!;
  }

  @override
  Future<SesiOpname> tutupOpname(int id) async {
    aksi.add('tutup');
    return sesi = _sesi({'status': 'ditutup'});
  }

  @override
  Future<RingkasanSelisih> selisihOpname(int id) async {
    final j = _peta('opname_selisih_staf');
    for (final b in j['barang'] as List) {
      for (final s in (b as Map)['selisih'] as List) {
        (s as Map)['alasan'] = null;
      }
    }
    return RingkasanSelisih.dariJson(j);
  }

  @override
  Future<SesiOpname> alasanOpname(int id, List<SelisihTanggal> baris) async {
    alasan.addAll(baris.map((b) => '${b.id} ${b.alasan} ${b.catatan}'));
    return sesi!;
  }

  @override
  Future<SesiOpname> kirimOpname(int id) async {
    aksi.add('kirim');
    return sesi = _sesi({'status': 'menunggu'});
  }
}

Future<_ApiPalsu> _pasang(WidgetTester t, SesiOpname? sesi) async {
  t.view.physicalSize = const Size(480, 1200);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _ApiPalsu(sesi);
  await t.pumpWidget(ProviderScope(
    overrides: [apiGudangProvider.overrideWithValue(api)],
    child: MaterialApp(theme: TemaTani.buat(skala: SkalaTani.pda), home: const LayarOpname()),
  ));
  await t.pumpAndSettle();
  return api;
}

Future<void> _scan(WidgetTester t, String kode) async {
  await t.enterText(find.byKey(const Key('kolom-scan')), kode);
  await t.testTextInput.receiveAction(TextInputAction.done);
  await t.pumpAndSettle();
}

Future<void> _ketuk(WidgetTester t, Finder f) async {
  await t.ensureVisible(f);
  await t.tap(f);
  await t.pumpAndSettle();
}

/// Isi jumlah lewat keypad pada kotak "baik-0", "rusak-1", dst.
Future<void> _isi(WidgetTester t, String kotak, String jumlah) async {
  final k = find.byKey(Key(kotak));
  await _ketuk(t, find.descendant(of: k, matching: find.byType(InkWell)).at(1));
  await t.enterText(find.descendant(of: find.byType(AlertDialog), matching: find.byType(TextField)), jumlah);
  await _ketuk(t, find.text('OK'));
}

void main() {
  setUp(() => BunyiPda.aktif = false);

  testWidgets('mulai per kategori wajib memilih kategori', (t) async {
    final api = await _pasang(t, null);
    await _ketuk(t, find.text('Per kategori'));
    expect(t.widget<TombolBawah>(find.byType(TombolBawah)).onPressed, isNull);
    await _ketuk(t, find.text('Pilih kategori'));
    await t.tap(find.text('Herbisida').last);
    await t.pumpAndSettle();
    await _ketuk(t, find.text('MULAI MENGHITUNG'));
    expect(api.aksi, ['mulai kategori 3']);
    expect(find.text('1 / 30 barang'), findsOneWidget);
  });

  testWidgets('scan: semua tanggal tercatat wajib diisi, termasuk 0, dan tanggal lain bisa ditambah', (t) async {
    final api = await _pasang(t, _sesi());
    await _scan(t, '111');
    expect(find.text('ED 10/07/2027'), findsOneWidget);
    await _isi(t, 'baik-0', '7');
    expect(find.text('ISI SEMUA JUMLAH DULU'), findsOneWidget);
    await _ketuk(t, find.descendant(of: find.byKey(const Key('baik-1')), matching: find.text('Tidak ada (0)')));
    await _ketuk(t, find.text('Ada yang rusak').first);
    expect(find.text('ISI SEMUA JUMLAH DULU'), findsOneWidget);
    await _isi(t, 'rusak-0', '2');
    await _ketuk(t, find.text('SIMPAN'));
    expect(api.hitungan.single.$1, 'baru');
    expect(api.hitungan.single.$3, '2027-07-10 7.000 2.000, 2028-05-13 0.000 null');
    expect(find.text('1 / 30 barang'), findsOneWidget, reason: 'kembali ke sesi');
  });

  testWidgets('koneksi putus: isian dikunci dan kirim ulang memakai kunci yang sama', (t) async {
    final api = await _pasang(t, _sesi());
    api
      ..barang = 'opname_barang_dihitung'
      ..galat.add(GalatApi('Koneksi terputus.', terputus: true));
    await _scan(t, '111');
    await _ketuk(t, find.text('Tambah'));
    await _isi(t, 'baik-0', '3');
    await _ketuk(t, find.text('SIMPAN'));
    expect(find.textContaining('Isian dikunci'), findsOneWidget);
    await _ketuk(t, find.text('SIMPAN'));
    expect(api.hitungan.map((h) => h.$1), ['tambah', 'tambah']);
    expect(api.hitungan.map((h) => h.$2).toSet(), hasLength(1));
    expect(api.hitungan.map((h) => h.$3).toSet(), {'2027-07-10 3.000 null'});
  });

  testWidgets('stok berubah sejak scan: isian dikosongkan dan harus dihitung ulang', (t) async {
    final api = await _pasang(t, _sesi());
    api
      ..barang = 'opname_barang_dihitung'
      ..galat.add(GalatApi('Stok Ally baru saja berubah.', status: 409, data: {'kode': 'stok_berubah'}));
    await _scan(t, '111');
    await _ketuk(t, find.text('Tambah'));
    await _isi(t, 'baik-0', '3');
    await _ketuk(t, find.text('SIMPAN'));
    expect(find.text('Hitung semuanya dari awal.'), findsOneWidget);
    expect(find.text('Belum diisi'), findsNWidgets(2));
    await _isi(t, 'baik-0', '4');
    await _isi(t, 'baik-1', '5');
    await _ketuk(t, find.text('SIMPAN'));
    expect(api.hitungan.last.$1, 'ganti');
  });

  testWidgets('PDA lain lebih dulu: pilih Tambah atau Ganti tanpa mengisi ulang', (t) async {
    final api = await _pasang(t, _sesi());
    api.galat.add(GalatApi('Sudah dihitung.', status: 409, data: {'kode': 'sudah_dihitung'}));
    await _scan(t, 'ally');
    await _ketuk(t, find.text('Ally'));
    await _isi(t, 'baik-0', '3');
    await _isi(t, 'baik-1', '1');
    api.barang = 'opname_barang_dihitung';
    await _ketuk(t, find.text('SIMPAN'));
    await _ketuk(t, find.text('Tambah'));
    await _ketuk(t, find.text('SIMPAN'));
    expect(api.hitungan.map((h) => h.$1), ['baru', 'tambah']);
    expect(api.hitungan.map((h) => h.$3).toSet(), hasLength(1));
  });

  testWidgets('tutup sesi tertahan sampai daftar belum dihitung kosong', (t) async {
    final api = await _pasang(t, _sesi());
    api.belum = [const BarangBelum(produkId: 9, nama: 'Urea', penanda: 77)];
    await _ketuk(t, find.text('TUTUP SESI'));
    expect(find.text('Belum dihitung (1)'), findsOneWidget);
    await _ketuk(t, find.text('Memang tidak ada'));
    await _ketuk(t, find.text('Ya, tidak ada'));
    expect(api.aksi, ['tidak ada 9 77']);
    await _ketuk(t, find.text('Kembali ke sesi'));
    await _ketuk(t, find.text('TUTUP SESI'));
    await _ketuk(t, find.text('Tutup sesi'));
    expect(api.aksi.last, 'tutup');
    expect(find.text('2 dari 4 barang berselisih'), findsOneWidget);
  });

  testWidgets('ringkasan: kurang merah, lebih biru, alasan wajib sebelum dikirim, tanpa rupiah', (t) async {
    final api = await _pasang(t, _sesi({'status': 'ditutup'}));
    expect(t.widget<Text>(find.text('Kurang 1 botol')).style?.color, WarnaTani.bata600);
    expect(t.widget<Text>(find.text('Lebih 2 botol')).style?.color, WarnaTani.langit600);
    expect(find.textContaining('Rp'), findsNothing);
    await _ketuk(t, find.text('KIRIM KE PUSAT'));
    expect(find.textContaining('Pilih alasan selisih untuk Decis 25 EC 100 ml'), findsOneWidget);
    await _ketuk(t, find.byKey(const Key('alasan-1')));
    await t.tap(find.text('Hilang').last);
    await t.pumpAndSettle();
    await _ketuk(t, find.byKey(const Key('alasan-3')));
    expect(find.text('Dimusnahkan'), findsNothing);
    await t.tap(find.text('Lainnya').last);
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField), 'bonus supplier');
    await t.pump();
    await _ketuk(t, find.text('Simpan'));
    expect(api.alasan, ['1 hilang null', '3 lainnya bonus supplier']);
    await _ketuk(t, find.text('KIRIM KE PUSAT'));
    await _ketuk(t, find.text('Kirim'));
    expect(api.aksi, ['kirim']);
    expect(find.textContaining('Menunggu persetujuan pusat'), findsOneWidget);
    expect(find.text('KIRIM KE PUSAT'), findsNothing);
  });

  testWidgets('dikembalikan pusat: catatan dan daftar hitung ulang tampil', (t) async {
    final api = _ApiPalsu(_sesi({'putaran': 2, 'hitung_ulang': 1, 'catatan_pusat': 'cek rak belakang'}))..belum = [const BarangBelum(produkId: 15, nama: 'Ally', penanda: 1)];
    await t.pumpWidget(ProviderScope(
      overrides: [apiGudangProvider.overrideWithValue(api)],
      child: MaterialApp(theme: TemaTani.buat(skala: SkalaTani.pda), home: const LayarOpname()),
    ));
    await t.pumpAndSettle();
    expect(find.textContaining('cek rak belakang'), findsOneWidget);
    expect(find.byIcon(LucideIcons.ellipsisVertical), findsNothing);
    await _ketuk(t, find.text('Ally'));
    expect(find.text('Hitung barang'), findsOneWidget);
  });
}
