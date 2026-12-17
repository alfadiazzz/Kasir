import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/data/sinkron_katalog.dart';
import 'package:tani99_kasir/data/katalog_lokal.dart';
import 'package:tani99_kasir/struk/layanan_struk.dart';
import 'package:tani99_kasir/transaksi/layar_transaksi.dart';
import 'package:tani99_kasir/transaksi/state.dart';

Map<String, dynamic> _harga(int e, int l, int g) => {
      for (final (t, h) in [('eceran', e), ('langganan', l), ('grosir', g)]) t: {'harga': h, 'sumber': 'dasar', 'berlaku_sampai': null},
    };

Map<String, dynamic> _produk(int id, String nama, String barcode, int harga, {bool curah = false, String stok = '50.000'}) => {
      'id': id, 'kode': 'K$id', 'kode_internal': null, 'nama': nama, 'merek': null, 'kategori': 'x', 'dijual_curah': curah, 'punya_kedaluwarsa': false,
      'stok': stok, 'ed_terdekat': null,
      'satuan': [
        {'id': id * 10, 'nama': 'botol', 'faktor': '1.000', 'adalah_dasar': true, 'barcode': barcode, 'harga': _harga(harga, harga - 500, harga - 1000)},
      ],
    };

class _ApiPalsu extends ApiKasir {
  _ApiPalsu() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  final dikirim = <Map<String, dynamic>>[];
  var terputus = false;

  @override
  Future<Map<String, String>> pengaturan() async => {'kas_tombol_cepat': '50000;75000', 'ed_peringatan_kasir_hari': '30'};

  @override
  Future<List<Rekening>> daftarRekening() async => const [Rekening(id: 1, bank: 'BCA', nomor: '123', atasNama: 'Tani 99')];

  @override
  Future<HasilKirimTransaksi> kirimTransaksi(Map<String, dynamic> isi, {required String kunci}) async {
    if (terputus) throw GalatApi('putus', terputus: true);
    dikirim.add({...isi, 'kunci': kunci});
    final total = (isi['baris'] as List).fold<int>(0, (a, b) => a + (b['harga_satuan'] as int));
    return HasilKirimTransaksi(
      Transaksi.dariJson({
        'id': 1, 'nomor': 'T99-NGW-261217-001', 'dibuat_pada': '2026-12-17T09:00:00+07:00', 'status': 'selesai', 'tingkat': 'eceran', 'jumlah_item': 1,
        'total': total, 'dibayar': total, 'kembalian': 0, 'cetak_ulang': 0, 'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'N', 'jenis': 'cabang'},
        'kasir': {'id': 1, 'nama': 'K'}, 'pelanggan': null, 'baris': [],
        'pembayaran': [{'metode': 'tunai', 'jumlah': total, 'uang_diterima': total, 'rekening': null, 'referensi': null}],
      }),
      const {},
    );
  }
}

class _StrukPalsu implements LayananStruk {
  final dicetak = <(String, bool)>[];

  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async => dicetak.add((t.nomor, bukaLaci));

  @override
  Future<void> ujiCetak({bool denganLaci = false}) async {}

  @override
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1}) async {}
}

void main() {
  late _ApiPalsu api;
  late _StrukPalsu struk;
  late ProviderContainer wadah;

  Future<void> pasang(WidgetTester t, {bool kasBuka = true}) async {
    t.view.physicalSize = const Size(1366, 768);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    api = _ApiPalsu();
    struk = _StrukPalsu();
    final katalog = KatalogLokal();
    final simpan = PenyimpananMemori();
    wadah = ProviderContainer(overrides: [
      penyimpananProvider.overrideWithValue(simpan),
      apiKasirProvider.overrideWithValue(api),
      layananStrukProvider.overrideWithValue(struk),
      katalogProvider.overrideWithValue(katalog),
      bunyiAktifProvider.overrideWith((ref) => false),
      kasProvider.overrideWith((ref) async => KasAktif(aktif: kasBuka ? const SesiKas(id: 1, tanggal: '2026-12-17', status: 'buka', modalAwal: 100000) : null)),
      sinkronProvider.overrideWithValue(SinkronKatalog(katalog: katalog, simpan: simpan, ambil: ({sejak, setelah, batas = 1000}) async => HalamanKatalog.dariJson({
            'waktu_server': 'w', 'penuh': true, 'segarkan_pada': null, 'jumlah_produk': 3, 'jumlah_satuan': 3, 'lanjut': null, 'dihapus': [],
            'produk': [
              _produk(1, 'Decis 100 ml', '8990000001', 38000),
              _produk(2, 'Decis 250 ml', '8990000002', 86000),
              _produk(3, 'Urea curah', '8990000003', 7500, curah: true),
            ],
          }))),
    ]);
    addTearDown(wadah.dispose);
    await t.pumpWidget(UncontrolledProviderScope(
      container: wadah,
      child: MaterialApp(theme: TemaTani.buat(), home: const Scaffold(body: LayarTransaksi(sinkronDetik: 3600))),
    ));
    await t.pumpAndSettle();
  }

  Future<void> ketik(WidgetTester t, String teks) async {
    await t.enterText(find.byType(TextField).first, teks);
    await t.pump();
  }

  testWidgets('scan barcode + Enter menambah baris; scan lagi menambah jumlah; barcode asing ditolak', (t) async {
    await pasang(t);
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    expect(find.text('Decis 100 ml'), findsOneWidget);
    expect(wadah.read(keranjangProvider).total, 38000);
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    expect(wadah.read(keranjangProvider).baris.single.jumlahMilli, 2000);

    await ketik(t, '0000');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    expect(find.textContaining('tidak dikenal'), findsOneWidget);
  });

  testWidgets('ketik nama → saran maks 8, ↓ Enter memilih', (t) async {
    await pasang(t);
    await ketik(t, 'decis');
    expect(find.textContaining('stok'), findsNWidgets(2));
    await t.sendKeyEvent(LogicalKeyboardKey.arrowDown);
    await t.pump();
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    expect(wadah.read(keranjangProvider).baris.single.produk.nama, 'Decis 250 ml');
  });

  testWidgets('+ / − mengubah jumlah, − sampai nol menghapus baris', (t) async {
    await pasang(t);
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    await t.sendKeyEvent(LogicalKeyboardKey.numpadAdd);
    await t.pump();
    expect(wadah.read(keranjangProvider).baris.single.jumlahMilli, 2000);
    await t.sendKeyEvent(LogicalKeyboardKey.numpadSubtract);
    await t.sendKeyEvent(LogicalKeyboardKey.numpadSubtract);
    await t.pump();
    expect(wadah.read(keranjangProvider).kosong, isTrue);
  });

  testWidgets('F6 menahan, Shift+F6 membuka lagi', (t) async {
    await pasang(t);
    await ketik(t, '8990000002');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    await t.sendKeyEvent(LogicalKeyboardKey.f6);
    await t.pumpAndSettle();
    expect(wadah.read(keranjangProvider).kosong, isTrue);
    expect(wadah.read(tahananProvider), hasLength(1));

    await t.sendKeyDownEvent(LogicalKeyboardKey.shiftLeft);
    await t.sendKeyEvent(LogicalKeyboardKey.f6);
    await t.sendKeyUpEvent(LogicalKeyboardKey.shiftLeft);
    await t.pumpAndSettle();
    expect(find.text('Transaksi ditahan'), findsOneWidget);
    await t.tap(find.textContaining('Decis 250 ml').last);
    await t.pumpAndSettle();
    expect(wadah.read(keranjangProvider).total, 86000);
    expect(wadah.read(tahananProvider), isEmpty);
  });

  testWidgets('F12 → Bayar tunai uang pas: terkirim sekali, struk + laci, keranjang kosong', (t) async {
    await pasang(t);
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    expect(find.text('Pembayaran'), findsOneWidget);
    expect(find.text('50rb'), findsOneWidget, reason: 'tombol cepat dari pengaturan server');
    await t.tap(find.text('Uang pas'));
    await t.pump();
    await t.tap(find.text('Selesai  Enter'));
    await t.pumpAndSettle();
    expect(api.dikirim, hasLength(1));
    expect(api.dikirim.single['pembayaran'], [
      {'metode': 'tunai', 'uang_diterima': 38000},
    ]);
    expect(struk.dicetak, [('T99-NGW-261217-001', true)]);
    expect(wadah.read(keranjangProvider).kosong, isTrue);
  });

  testWidgets('Bayar saat offline: dialog tetap bisa, keranjang masuk antrean, struk setelah tersambung dengan kunci sama', (t) async {
    await pasang(t);
    api.terputus = true;
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    await t.tap(find.text('Uang pas'));
    await t.pump();
    await t.tap(find.text('Selesai  Enter'));
    await t.pumpAndSettle();
    expect(struk.dicetak, isEmpty);
    expect(wadah.read(antreanProvider).menunggu, 1);
    expect(find.textContaining('Menunggu koneksi'), findsWidgets);

    api.terputus = false;
    await wadah.read(antreanProvider).prosesSekali();
    await t.pump();
    expect(api.dikirim, hasLength(1));
    expect(struk.dicetak, hasLength(1));
    expect(wadah.read(antreanProvider).menunggu, 0);
  });

  testWidgets('kas belum dibuka → minta buka kas', (t) async {
    await pasang(t, kasBuka: false);
    expect(find.text('Buka kas dulu sebelum berjualan.'), findsOneWidget);
  });
}
