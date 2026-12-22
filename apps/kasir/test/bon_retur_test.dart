import 'dart:convert';
import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/bon/layar_bon.dart';
import 'package:tani99_kasir/retur/layar_retur.dart';
import 'package:tani99_kasir/struk/layanan_struk.dart';
import 'package:tani99_kasir/transaksi/state.dart';

/// Respons server sungguhan dari fixture core (K-317).
Map<String, dynamic> _fx(String nama) => (jsonDecode(File('../../packages/core/test/fixture/$nama.json').readAsStringSync()) as Map).cast<String, dynamic>();
Map<String, dynamic> _d(String nama) => (_fx(nama)['data'] as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _l(String nama) => (_fx(nama)['data'] as List).map((e) => (e as Map).cast<String, dynamic>()).toList();

class _Api extends ApiKasir {
  _Api() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  final panggilan = <String>[];
  Map<String, dynamic>? isiPelunasan;
  Map<String, dynamic>? isiRetur;
  var returMenunggu = false;

  @override
  Future<List<Pelanggan>> daftarPelanggan({String? cari}) async => _l('pelanggan_cari').map(Pelanggan.dariJson).toList();

  @override
  Future<DaftarBon> bonPelanggan(int pelangganId, {bool semua = false}) async => DaftarBon.dariJson(_d('bon_pelanggan'));

  @override
  Future<List<Rekening>> daftarRekening() async => const [Rekening(id: 1, bank: 'BCA', nomor: '123', atasNama: 'Tani 99')];

  @override
  Future<Pelunasan> bayarBon(Map<String, dynamic> isi, {required String kunci}) async {
    isiPelunasan = isi;
    return Pelunasan.dariJson(_d('pelunasan'));
  }

  @override
  Future<List<Pelunasan>> daftarPelunasan({Map<String, dynamic>? query}) async => _l('pelunasan_hari_ini').map(Pelunasan.dariJson).toList();

  @override
  Future<TokenOtorisasi> mintaOtorisasi({required String pin, required String aksi, String? subjek}) async {
    panggilan.add('pin:$aksi:$subjek');
    return TokenOtorisasi(token: 'tok', aksi: aksi, kedaluwarsa: DateTime(2030), namaPemberi: 'Bu Wulan');
  }

  @override
  Future<Pelunasan> batalkanPelunasan(int id, {required String token, required String alasan}) async {
    panggilan.add('batal-pl:$id:$token:$alasan');
    return Pelunasan.dariJson(_d('pelunasan'));
  }

  @override
  Future<(Pelanggan, List<Map<String, dynamic>>)> detailPelanggan(int id) async => (
        Pelanggan.dariJson(_l('pelanggan_cari').first),
        [
          {'id': 9, 'nomor': 'T99-NGW-261214-001', 'lokasi': 'Cabang Ngawi', 'total': 73000, 'status': 'selesai', 'dibuat_pada': '2026-12-14T09:00:00+07:00'},
          {'id': 8, 'nomor': 'T99-NGW-261213-004', 'lokasi': 'Cabang Ngawi', 'total': 10000, 'status': 'batal', 'dibuat_pada': '2026-12-13T09:00:00+07:00'},
        ],
      );

  @override
  Future<CariRetur> cariRetur(String nomor) async {
    panggilan.add('cari:$nomor');
    return CariRetur.dariJson(_d('retur_cari'));
  }

  @override
  Future<Retur> ajukanRetur(Map<String, dynamic> isi, {required String kunci}) async {
    isiRetur = isi;
    return Retur.dariJson(_d(returMenunggu ? 'retur_menunggu' : 'retur'));
  }

  @override
  Future<List<Retur>> daftarRetur({Map<String, dynamic>? query}) async =>
      query?['status'] != null
          ? _l('retur_belum_diproses').map(Retur.dariJson).toList()
          // seperti server: daftar hari ini juga memuat retur yang masih menunggu
          : [..._l('retur_belum_diproses').map(Retur.dariJson), Retur.dariJson(_d('retur'))];
}

class _Struk implements LayananStruk {
  final dicetak = <String>[];

  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async {}

  @override
  Future<void> ujiCetak({bool denganLaci = false}) async {}

  @override
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1}) async {}

  @override
  Future<void> cetakPelunasan(Pelunasan p, {bool ulang = false, bool bukaLaci = false}) async => dicetak.add('${p.nomor}:$ulang:$bukaLaci');

  @override
  Future<void> cetakRetur(Retur r, {bool ulang = false, bool bukaLaci = false}) async => dicetak.add('${r.nomor}:$ulang:$bukaLaci');
}

void main() {
  late _Api api;
  late _Struk struk;

  Future<void> pasang(WidgetTester t, Widget layar, {bool online = true}) async {
    t.view.physicalSize = const Size(1366, 768);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    api = _Api();
    struk = _Struk();
    await t.pumpWidget(ProviderScope(
      overrides: [
        apiKasirProvider.overrideWithValue(api),
        layananStrukProvider.overrideWithValue(struk),
        koneksiProvider.overrideWithValue(AsyncData(online)),
        kasProvider.overrideWith((ref) async => const KasAktif()),
      ],
      child: MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: layar)),
    ));
    await t.pumpAndSettle();
  }

  test('alokasi pelunasan: bon tertua dulu', () {
    final bon = DaftarBon.dariJson(_d('bon_pelanggan')).bon; // sisa per bon dari server
    final total = bon.fold<int>(0, (a, b) => a + b.sisa);
    expect(rencanaAlokasi(bon, total), (lunas: bon.length, sebagian: 0));
    final tertua = ([...bon]..sort((a, b) => a.tanggal.compareTo(b.tanggal))).first;
    expect(rencanaAlokasi(bon, tertua.sisa - 1), (lunas: 0, sebagian: 1));
  });

  test('jumlah retur: koma jadi titik, nol/aneh ditolak; perkiraan nilai tanpa float', () {
    expect(jumlahRetur('2,5'), '2.5');
    expect(jumlahRetur('0'), isNull);
    expect(jumlahRetur('1.2345'), isNull);
    expect(jumlahRetur(''), isNull);
    expect(perkiraanNilai('2.5', 7500), 18750);
    expect(perkiraanNilai('1', 36500), 36500);
  });

  testWidgets('Bon & Pelunasan: F4 pelanggan → lunasi semua tunai → simpan, struk + laci', (t) async {
    await pasang(t, const LayarBon());
    await t.tap(find.text('Cari pelanggan  F4'));
    await t.pumpAndSettle();
    await t.tap(find.text('Pak Slamet'));
    await t.pumpAndSettle();
    final d = DaftarBon.dariJson(_d('bon_pelanggan'));
    expect(find.textContaining('Sisa bon ${FormatTani.rupiah(d.sisaBon)}'), findsOneWidget);
    for (final b in d.bon) {
      expect(find.text(b.nomorTransaksi), findsOneWidget);
    }
    await t.tap(find.text('Lunasi semua'));
    await t.pumpAndSettle();
    expect(find.text('Lunas: ${d.bon.length} bon, sebagian: 0 bon'), findsOneWidget);
    await t.tap(find.text('Simpan & cetak struk'));
    await t.pumpAndSettle();
    expect(api.isiPelunasan, {'pelanggan_id': d.pelangganId, 'jumlah': d.sisaBon, 'metode': 'tunai', 'uang_diterima': d.sisaBon});
    final pl = Pelunasan.dariJson(_d('pelunasan'));
    expect(struk.dicetak, ['${pl.nomor}:false:true']);
  });

  testWidgets('Bon & Pelunasan offline: tombol simpan nonaktif', (t) async {
    await pasang(t, const LayarBon(), online: false);
    await t.tap(find.text('Cari pelanggan  F4'));
    await t.pumpAndSettle();
    await t.tap(find.text('Pak Slamet'));
    await t.pumpAndSettle();
    await t.tap(find.text('Lunasi semua'));
    await t.pumpAndSettle();
    expect(find.text('Pelunasan hanya bisa disimpan saat online.'), findsOneWidget);
    expect(t.widget<FilledButton>(find.widgetWithText(FilledButton, 'Simpan & cetak struk')).onPressed, isNull);
  });

  testWidgets('Pelunasan hari ini: batalkan → alasan → PIN Owner/Admin', (t) async {
    await pasang(t, const LayarBon());
    await t.tap(find.text('Pelunasan hari ini'));
    await t.pumpAndSettle();
    final pl = Pelunasan.dariJson(_l('pelunasan_hari_ini').first);
    await t.tap(find.text('Batalkan').first);
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField), 'Salah pelanggan');
    await t.pump();
    await t.tap(find.text('Lanjut ke PIN'));
    await t.pumpAndSettle();
    for (final d in '123456'.split('')) {
      await t.tap(find.text(d).last);
      await t.pump();
    }
    await t.pumpAndSettle();
    expect(api.panggilan, ['pin:batalkan_pelunasan:${pl.id}', 'batal-pl:${pl.id}:tok:Salah pelanggan']);
  });

  testWidgets('Retur: scan struk → jumlah + tersegel → simpan, struk retur', (t) async {
    await pasang(t, const LayarRetur());
    final c = CariRetur.dariJson(_d('retur_cari'));
    await t.enterText(find.byType(TextField).first, c.nomor);
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pumpAndSettle();
    expect(api.panggilan, ['cari:${c.nomor}']);
    final tombol = find.widgetWithText(FilledButton, 'Simpan retur & cetak struk');
    expect(t.widget<FilledButton>(tombol).onPressed, isNull, reason: 'belum ada jumlah & belum tersegel');
    await t.enterText(find.widgetWithText(TextField, 'maks ${FormatTani.jumlah(c.baris.first.bisaRetur)}'), '1');
    await t.tap(find.text('Kemasan masih tersegel'));
    await t.pump();
    expect(find.text(FormatTani.rupiah(c.baris.first.hargaSatuan)), findsOneWidget, reason: 'perkiraan nilai');
    await t.tap(tombol);
    await t.pumpAndSettle();
    expect(api.isiRetur, {
      'transaksi_id': c.transaksiId,
      'baris': [
        {'transaksi_baris_id': c.baris.first.id, 'jumlah': '1', 'kondisi': 'baik'},
      ],
      'tersegel': true,
      'metode_uang': 'tunai',
    });
    final r = Retur.dariJson(_d('retur'));
    expect(struk.dicetak, ['${r.nomor}:false:${r.metodeUang == 'tunai' && r.uangKembali > 0}']);
  });

  testWidgets('Retur hari ini: yang menunggu tampil di "Belum diproses" tanpa tombol Proses', (t) async {
    await pasang(t, const LayarRetur());
    await t.tap(find.text('Retur hari ini'));
    await t.pumpAndSettle();
    final m = Retur.dariJson(_l('retur_belum_diproses').single);
    expect(find.textContaining(m.nomor), findsOneWidget);
    expect(find.text('Menunggu'), findsOneWidget, reason: 'retur menunggu tidak tampil dua kali');
    expect(find.text('Proses'), findsNothing);
  });

  test('jumlah retur melebihi maks dihitung tanpa float', () {
    expect(melebihiMaks('2', '1.000'), isTrue);
    expect(melebihiMaks('1.001', '1.000'), isTrue);
    expect(melebihiMaks('1', '1.000'), isFalse);
    expect(melebihiMaks('0.5', '2.000'), isFalse);
  });

  testWidgets('Retur di atas maks: tombol simpan mati dan ada pesan', (t) async {
    await pasang(t, const LayarRetur());
    final c = CariRetur.dariJson(_d('retur_cari'));
    await t.enterText(find.byType(TextField).first, c.nomor);
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pumpAndSettle();
    final maks = c.baris.first.bisaRetur;
    await t.enterText(find.widgetWithText(TextField, 'maks ${FormatTani.jumlah(maks)}'), '${int.parse(maks.split('.').first) + 1}');
    await t.tap(find.text('Kemasan masih tersegel'));
    await t.pump();
    final pesan = find.text('${c.baris.first.namaProduk}: lebih dari maks ${FormatTani.jumlah(maks)}.');
    expect(pesan, findsOneWidget);
    // Pesan di bawah tabel, bukan di kolom isian 90 px yang memotongnya jadi "Lebih d…".
    expect(find.descendant(of: find.byType(TextField), matching: pesan), findsNothing);
    expect(t.widget<FilledButton>(find.widgetWithText(FilledButton, 'Simpan retur & cetak struk')).onPressed, isNull);
  });

  testWidgets('Retur tanpa struk: cari pelanggan → pilih transaksi dari riwayat (yang batal tidak tampil)', (t) async {
    await pasang(t, const LayarRetur());
    await t.tap(find.text('Tanpa struk: cari pelanggan'));
    await t.pumpAndSettle();
    await t.tap(find.text('Pak Slamet'));
    await t.pumpAndSettle();
    expect(find.text('T99-NGW-261213-004'), findsNothing);
    await t.tap(find.text('T99-NGW-261214-001'));
    await t.pumpAndSettle();
    expect(api.panggilan, ['cari:T99-NGW-261214-001']);
  });
}
