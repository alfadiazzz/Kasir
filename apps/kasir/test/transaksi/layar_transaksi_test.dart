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

  var batas = 500000;
  var statusIzin = 'menunggu';
  final panggilan = <String>[];

  @override
  Future<DaftarBon> bonPelanggan(int pelangganId, {bool semua = false}) async => DaftarBon.dariJson({
        'pelanggan': {'id': pelangganId, 'nama': 'Pak Slamet', 'batas_bon': batas, 'saldo_poin': 40},
        'sisa_bon': 480000,
        'bon': [],
      });

  @override
  Future<Persetujuan> mintaIzinBon({required int pelangganId, required int bon}) async {
    panggilan.add('izin:$pelangganId:$bon');
    return _izin(statusIzin);
  }

  @override
  Future<Persetujuan> persetujuan(int id) async {
    panggilan.add('cek:$id');
    return _izin(statusIzin);
  }

  @override
  Future<void> batalkanPersetujuan(int id) async => panggilan.add('batal:$id');

  @override
  Future<TokenOtorisasi> mintaOtorisasi({required String pin, required String aksi, String? subjek}) async {
    panggilan.add('pin:$aksi:$subjek');
    return TokenOtorisasi(token: 'tok-owner', aksi: aksi, kedaluwarsa: DateTime(2030), namaPemberi: 'Pak Harto');
  }

  Persetujuan _izin(String status) => Persetujuan.dariJson({
        'id': 9, 'jenis': 'bon_lewat_batas', 'status': status, 'data': {}, 'diminta_oleh': {'id': 1, 'nama': 'Rina'}, 'dibuat_pada': '2026-12-17T09:00:00+07:00',
      });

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

  @override
  Future<void> cetakPelunasan(Pelunasan p, {bool ulang = false, bool bukaLaci = false}) async {}

  @override
  Future<void> cetakRetur(Retur r, {bool ulang = false, bool bukaLaci = false}) async {}
}

void main() {
  late _ApiPalsu api;
  late _StrukPalsu struk;
  late ProviderContainer wadah;

  Future<void> pasang(WidgetTester t, {bool kasBuka = true, bool kasTutup = false}) async {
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
      kasProvider.overrideWith((ref) async => KasAktif(aktif: kasBuka ? SesiKas(id: 1, tanggal: '2026-12-17', status: kasTutup ? 'tutup' : 'buka', modalAwal: 100000) : null)),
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

  testWidgets('dialog jumlah curah: barcode yang discan ditolak dan isian dikosongkan, jumlah wajar diterima', (t) async {
    await pasang(t);
    await ketik(t, '8990000003');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pumpAndSettle();
    final isian = find.descendant(of: find.byType(AlertDialog), matching: find.byType(TextField));
    for (final barcode in ['89900000990028', '8990000001', '12345678', '00012345']) {
      await t.enterText(isian, barcode);
      await t.testTextInput.receiveAction(TextInputAction.done);
      await t.pumpAndSettle();
      expect(find.textContaining('bukan jumlah'), findsOneWidget, reason: barcode);
      expect(t.widget<TextField>(isian).controller!.text, isEmpty);
      expect(t.state<EditableTextState>(find.descendant(of: isian, matching: find.byType(EditableText))).widget.focusNode.hasFocus, isTrue);
      expect(wadah.read(keranjangProvider).kosong, isTrue);
    }
    await t.enterText(isian, '2,5');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pumpAndSettle();
    expect(wadah.read(keranjangProvider).total, 18750);
  });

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

  testWidgets('Uang pas lalu Enter langsung menyelesaikan pembayaran', (t) async {
    await pasang(t);
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    await t.tap(find.text('Uang pas'));
    await t.pump();
    // Fokus harus kembali ke kolom uang; kalau tertinggal di tombol, Enter hanya menekan "Uang pas" lagi.
    final kolom = find.descendant(of: find.widgetWithText(TextField, 'Uang diterima'), matching: find.byType(EditableText));
    expect(t.widget<EditableText>(kolom).focusNode.hasFocus, isTrue);
    await t.testTextInput.receiveAction(TextInputAction.done); // Enter di kolom uang
    await t.pumpAndSettle();
    expect(find.text('Pembayaran'), findsNothing);
    expect(api.dikirim, hasLength(1));
  }, variant: TargetPlatformVariant.only(TargetPlatform.windows)); // di desktop, klik di luar kolom melepas fokusnya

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

  testWidgets('B4: kas hari ini sudah ditutup → tidak bisa berjualan, tanpa tombol Buka kas (K-209)', (t) async {
    await pasang(t, kasTutup: true);
    expect(find.text('Kas hari ini sudah ditutup.'), findsOneWidget);
    expect(find.text('Buka kas'), findsNothing, reason: 'buka kas kedua hari ini pasti ditolak server');
    expect(find.text('BAYAR  F12'), findsNothing);
  });

  Future<void> pilihSlamet(WidgetTester t) async {
    wadah.read(keranjangProvider.notifier).ubah((k) => k.pelanggan = Pelanggan.dariJson({
          'id': 7, 'nama': 'Pak Slamet', 'tingkat': 'langganan', 'no_hp': null, 'batas_bon': 500000, 'sisa_bon': 480000, 'saldo_poin': 40,
        }));
    await t.pump();
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
  }

  testWidgets('panel pelanggan menampilkan sisa bon, batas, poin', (t) async {
    await pasang(t);
    await pilihSlamet(t);
    expect(find.text('Sisa bon Rp480.000'), findsOneWidget);
    expect(find.text('Batas Rp500.000'), findsOneWidget);
    expect(find.text('Poin 40'), findsOneWidget);
  });

  testWidgets('tab Bon nonaktif untuk pelanggan Umum', (t) async {
    await pasang(t);
    await ketik(t, '8990000001');
    await t.testTextInput.receiveAction(TextInputAction.done);
    await t.pump();
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    final chip = t.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'Bon  Alt+3'));
    expect(chip.onSelected, isNull);
  });

  testWidgets('Bon dalam batas dengan DP tunai: kirim bon:true, DP tanpa kembalian', (t) async {
    await pasang(t);
    await pilihSlamet(t); // harga langganan 37.500: 480rb + 27.500 > 500rb, jadi batas dinaikkan server
    api.batas = 600000;
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    await t.sendKeyDownEvent(LogicalKeyboardKey.altLeft);
    await t.sendKeyEvent(LogicalKeyboardKey.digit3);
    await t.sendKeyUpEvent(LogicalKeyboardKey.altLeft);
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextField, 'DP (opsional)'), '10000');
    await t.pump();
    expect(find.text('Rp27.500'), findsOneWidget, reason: 'jadi bon');
    await t.tap(find.text('Selesai  Enter'));
    await t.pumpAndSettle();
    expect(api.dikirim.single['bon'], isTrue);
    expect(api.dikirim.single['pembayaran'], [
      {'metode': 'tunai', 'uang_diterima': 10000},
    ]);
    expect(api.dikirim.single.containsKey('persetujuan_id'), isFalse);
  });

  testWidgets('Bon lewat batas: minta izin owner, tunggu disetujui, kirim persetujuan_id', (t) async {
    await pasang(t);
    await pilihSlamet(t);
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    await t.tap(find.text('Bon  Alt+3'));
    await t.pumpAndSettle();
    expect(find.text('Selesai  Enter'), findsNothing);
    // Sisa 480.000 + bon 37.500 = 517.500, batas 500.000 (B2, keputusan pemilik 22-12-2026).
    expect(find.text('Lebih Rp17.500 dari batas Rp500.000. Perlu izin Owner.'), findsOneWidget);
    await t.tap(find.text('Minta izin owner'));
    await t.pump();
    await t.pump();
    expect(find.text('Menunggu persetujuan owner…'), findsOneWidget);
    expect(api.panggilan, ['izin:7:37500']);
    api.statusIzin = 'disetujui';
    await t.pump(const Duration(seconds: 5));
    await t.pumpAndSettle();
    expect(api.dikirim.single['bon'], isTrue);
    expect(api.dikirim.single['persetujuan_id'], 9);
    expect(api.dikirim.single['pembayaran'], isEmpty);
  });

  testWidgets('Bon lewat batas: batalkan permintaan → keranjang tetap', (t) async {
    await pasang(t);
    await pilihSlamet(t);
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    await t.tap(find.text('Bon  Alt+3'));
    await t.pumpAndSettle();
    await t.tap(find.text('Minta izin owner'));
    await t.pump();
    await t.pump();
    await t.tap(find.text('Batalkan permintaan'));
    await t.pumpAndSettle();
    expect(api.panggilan.last, 'batal:9');
    expect(api.dikirim, isEmpty);
    expect(wadah.read(keranjangProvider).kosong, isFalse);
  });

  testWidgets('Bon lewat batas: PIN Owner di sini → token izin_bon untuk pelanggan', (t) async {
    await pasang(t);
    await pilihSlamet(t);
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pumpAndSettle();
    await t.tap(find.text('Bon  Alt+3'));
    await t.pumpAndSettle();
    await t.tap(find.text('PIN Owner di sini'));
    await t.pumpAndSettle();
    for (final d in '123456'.split('')) {
      await t.tap(find.text(d).last);
      await t.pump();
    }
    await t.pumpAndSettle();
    expect(api.panggilan, ['pin:izin_bon:7']);
    expect(api.dikirim.single['token'], 'tok-owner');
  });
}
