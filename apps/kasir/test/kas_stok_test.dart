import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/katalog_lokal.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/kas/layar_kas.dart';
import 'package:tani99_kasir/stok/layar_stok.dart';
import 'package:tani99_kasir/struk/layanan_struk.dart';
import 'package:tani99_kasir/transaksi/antrean_kirim.dart';
import 'package:tani99_kasir/transaksi/state.dart';

Transaksi _trx(int id, {String status = 'selesai'}) => Transaksi.dariJson({
      'id': id, 'nomor': 'T99-NGW-261217-00$id', 'dibuat_pada': '2026-12-17T09:00:00+07:00', 'status': status, 'tingkat': 'eceran', 'jumlah_item': 1,
      'total': 38000, 'dibayar': 40000, 'kembalian': 2000, 'cetak_ulang': 0, 'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'N', 'jenis': 'cabang'},
      'kasir': {'id': 1, 'nama': 'Rina'}, 'pelanggan': null, 'baris': [], 'pembayaran': [],
    });

class _Api extends ApiKasir {
  _Api() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  KasAktif kas = const KasAktif();
  final panggilan = <String>[];
  var pinSalahDulu = false;

  @override
  Future<KasAktif> kasAktif() async => kas;

  @override
  Future<SesiKas> bukaKas(int modalAwal) async {
    panggilan.add('buka:$modalAwal');
    kas = const KasAktif(aktif: SesiKas(id: 1, tanggal: '2026-12-17', status: 'buka', modalAwal: 100000));
    return kas.aktif!;
  }

  @override
  Future<SesiKas> ringkasanKas(int id) async => const SesiKas(id: 1, tanggal: '2026-12-17', status: 'buka', modalAwal: 100000, tunai: 100000, transfer: 0, pengeluaran: 0, jumlahTransaksi: 4, uangSeharusnya: 200000);

  @override
  Future<SesiKas> tutupKas(int id, {Map<String, int>? rincian, int? uangDihitung, String? catatan}) async {
    panggilan.add('tutup:$rincian:$uangDihitung');
    const s = SesiKas(id: 1, tanggal: '2026-12-17', status: 'tutup', modalAwal: 100000, uangDihitung: 150000, selisih: -50000, selisihBesar: true);
    kas = const KasAktif(aktif: s); // seperti server: GET /kas/aktif tetap mengembalikan sesi hari ini, berstatus tutup
    return s;
  }

  @override
  Future<List<Transaksi>> daftarTransaksi({Map<String, dynamic>? query}) async => List.of(daftarHariIni);
  final daftarHariIni = [_trx(1), _trx(2, status: 'batal')];
  @override
  Future<HasilKirimTransaksi> kirimTransaksi(Map<String, dynamic> isi, {required String kunci}) async {
    daftarHariIni.insert(0, _trx(5));
    return HasilKirimTransaksi(_trx(5), const {});
  }

  @override
  Future<Transaksi> cetakUlang(int id) async {
    panggilan.add('cetakulang:$id');
    return _trx(id);
  }

  @override
  Future<TokenOtorisasi> mintaOtorisasi({required String pin, required String aksi, String? subjek}) async {
    panggilan.add('otorisasi:$pin:$aksi:$subjek');
    if (pinSalahDulu) {
      pinSalahDulu = false;
      throw GalatApi('PIN Owner/Admin salah. Sisa 4 percobaan sebelum perangkat dikunci.', status: 422);
    }
    return TokenOtorisasi(token: 'tok', aksi: aksi, kedaluwarsa: DateTime(2030), namaPemberi: 'Bu Wulan');
  }

  @override
  Future<Transaksi> batalkanTransaksi(int id, {required String token, required String alasan}) async {
    panggilan.add('batal:$id:$token:$alasan');
    return _trx(id, status: 'batal');
  }

  @override
  Future<(List<BatchStokInfo>, List<Map<String, dynamic>>)> stokPerBatch(int produkId) async => (const [
        BatchStokInfo(lokasiId: 2, namaLokasi: 'Cabang Ngawi', jumlah: '5.000', kondisi: 'baik', kedaluwarsa: '2027-01-12'),
        BatchStokInfo(lokasiId: 3, namaLokasi: 'Cabang Madiun', jumlah: '9.000', kondisi: 'baik'),
      ], const [
        <String, dynamic>{'nomor': 'SJ-261217-001', 'tujuan': {'id': 2, 'nama': 'Cabang Ngawi'}, 'jumlah': '12.000'},
        <String, dynamic>{'nomor': 'SJ-261217-002', 'tujuan': {'id': 3, 'nama': 'Cabang Madiun'}, 'jumlah': '7.000'},
      ]);

  @override
  Future<Persetujuan> ajukanHarga({required int satuanId, required String tingkat, required int hargaBaru, required String alasan, String? berlakuSampai}) async {
    panggilan.add('ajukan:$satuanId:$tingkat:$hargaBaru:$alasan:$berlakuSampai');
    return Persetujuan.dariJson({
      'id': 1, 'jenis': 'harga_cabang', 'status': 'menunggu', 'lokasi': null, 'diminta_oleh': {'id': 1, 'nama': 'R'}, 'data': {}, 'dibuat_pada': '2026-12-17T09:00:00+07:00',
    });
  }

  @override
  Future<List<Persetujuan>> pengajuanSaya() async => [
        Persetujuan.dariJson({
          'id': 9, 'jenis': 'harga_cabang', 'status': 'ditolak', 'lokasi': null, 'diminta_oleh': {'id': 1, 'nama': 'R'}, 'catatan': 'Terlalu murah',
          'data': {'nama_produk': 'Decis', 'satuan': 'botol', 'tingkat': 'eceran', 'harga_baru': 30000, 'alasan': 'saingan'}, 'dibuat_pada': '2026-12-17T09:00:00+07:00',
        }),
      ];
}

class _Struk implements LayananStruk {
  final catatan = <String>[];

  @override
  Future<void> cetak(Transaksi t, {bool ulang = false, bool bukaLaci = false}) async => catatan.add('cetak:${t.nomor}:$ulang');

  @override
  Future<void> ujiCetak({bool denganLaci = false}) async {}

  @override
  Future<void> cetakLabel({required String nama, required String barcode, required int harga, int salinan = 1}) async => catatan.add('label:$nama:$barcode:$harga:$salinan');

  @override
  Future<void> cetakPelunasan(Pelunasan p, {bool ulang = false, bool bukaLaci = false}) async {}

  @override
  Future<void> cetakRetur(Retur r, {bool ulang = false, bool bukaLaci = false}) async {}
}

ProdukKatalog get _decis => ProdukKatalog.dariJson({
      'id': 1, 'kode': 'DEC', 'kode_internal': null, 'nama': 'Decis 100 ml', 'merek': 'Bayer', 'kategori': 'x', 'dijual_curah': false, 'punya_kedaluwarsa': true, 'stok': '5.000', 'ed_terdekat': null,
      'satuan': [
        {'id': 10, 'nama': 'botol', 'faktor': '1.000', 'adalah_dasar': true, 'barcode': '8990000010010', 'harga': {for (final t in ['eceran', 'langganan', 'grosir']) t: {'harga': 38000, 'sumber': 'dasar', 'berlaku_sampai': null}}},
      ],
    });

void main() {
  late _Api api;
  late _Struk struk;
  late ProviderContainer wadah;

  Future<void> pasang(WidgetTester t, Widget layar) async {
    t.view.physicalSize = const Size(1366, 900);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    api = _Api();
    struk = _Struk();
    final katalog = KatalogLokal()..ganti([_decis]);
    final c = ProviderContainer(overrides: [
      penyimpananProvider.overrideWithValue(PenyimpananMemori()),
      apiKasirProvider.overrideWithValue(api),
      layananStrukProvider.overrideWithValue(struk),
      katalogProvider.overrideWithValue(katalog),
      pengaturanServerProvider.overrideWith((ref) async => {'kas_pecahan': '100000;50000;1000', 'selisih_kas_ambang': '10000'}),
    ]);
    addTearDown(c.dispose);
    wadah = c;
    await t.pumpWidget(UncontrolledProviderScope(container: c, child: MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: layar))));
    await t.pumpAndSettle();
  }

  testWidgets('kas belum dibuka: isi modal lalu buka kas', (t) async {
    await pasang(t, const LayarKas());
    expect(find.text('Buka kas'), findsWidgets);
    await t.enterText(find.byType(TextField).first, '100000');
    await t.tap(find.text('Buka kas  Enter'));
    await t.pumpAndSettle();
    expect(api.panggilan, ['buka:100000']);
    expect(find.textContaining('Uang seharusnya di laci'), findsOneWidget);
    expect(find.text('Rp200.000'), findsWidgets);
  });

  testWidgets('tutup kas per pecahan: selisih besar merah, rincian dikirim', (t) async {
    api = _Api();
    await pasang(t, const LayarKas());
    api.kas = const KasAktif(aktif: SesiKas(id: 1, tanggal: '2026-12-17', status: 'buka', modalAwal: 100000));
    // buka kas lewat UI agar provider memuat sesi
    await t.enterText(find.byType(TextField).first, '100000');
    await t.tap(find.text('Buka kas  Enter'));
    await t.pumpAndSettle();
    await t.tap(find.text('Tutup kas'));
    await t.pumpAndSettle();
    await t.enterText(find.byKey(const ValueKey('lembar-100000')), '1');
    await t.enterText(find.byKey(const ValueKey('lembar-50000')), '1');
    await t.pump();
    // dihitung 150.000 vs seharusnya 200.000 → selisih -50.000 (di atas ambang 10.000)
    final selisih = t.widget<Text>(find.byKey(const ValueKey('selisih')));
    expect(selisih.data, '-Rp50.000');
    expect(selisih.style?.color, WarnaTani.bata600);
    expect(find.textContaining('Selisih besar'), findsOneWidget);
    await t.tap(find.widgetWithText(FilledButton, 'Tutup kas').last);
    await t.pumpAndSettle();
    expect(api.panggilan.last, "tutup:{100000: 1, 50000: 1}:null");
    // B4: layar Kas menampilkan kas tertutup, tanpa tombol Tutup kas / Catat pengeluaran.
    expect(find.text('Kas 17-12-2026 · ditutup'), findsOneWidget);
    expect(find.text('Tutup kas'), findsNothing);
    expect(find.text('Catat pengeluaran'), findsNothing);
    expect(find.text('Uang dihitung'), findsOneWidget);
    expect(find.text('-Rp50.000'), findsOneWidget);
  });

  testWidgets('void: alasan → PIN salah diminta ulang → PIN benar membatalkan; hanya transaksi selesai bisa dibatalkan', (t) async {
    await pasang(t, const LayarKas());
    await t.tap(find.text('Transaksi hari ini'));
    await t.pumpAndSettle();
    expect(find.text('Batalkan'), findsOneWidget, reason: 'transaksi yang sudah batal tidak punya tombol');
    api.pinSalahDulu = true;
    await t.tap(find.text('Batalkan'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField).last, 'Pelanggan batal beli');
    await t.pump();
    await t.tap(find.text('Lanjut ke PIN'));
    await t.pumpAndSettle();
    for (final d in '111111'.split('')) {
      await t.tap(find.widgetWithText(OutlinedButton, d));
      await t.pump();
    }
    await t.pumpAndSettle();
    expect(find.textContaining('PIN Owner/Admin salah'), findsOneWidget);
    for (final d in '271828'.split('')) {
      await t.tap(find.widgetWithText(OutlinedButton, d));
      await t.pump();
    }
    await t.pumpAndSettle();
    expect(api.panggilan, ['otorisasi:111111:batalkan_transaksi:1', 'otorisasi:271828:batalkan_transaksi:1', 'batal:1:tok:Pelanggan batal beli']);
  });

  testWidgets('B3: Transaksi hari ini dimuat ulang tiap tab dibuka dan lewat tombol Muat ulang', (t) async {
    await pasang(t, const LayarKas());
    await t.tap(find.text('Transaksi hari ini'));
    await t.pumpAndSettle();
    expect(find.textContaining('T99-NGW-261217-003'), findsNothing);

    api.daftarHariIni.insert(0, _trx(3)); // penjualan baru dari layar Kasir
    await t.tap(find.text('Kas'));
    await t.pumpAndSettle();
    await t.tap(find.text('Transaksi hari ini'));
    await t.pumpAndSettle();
    expect(find.textContaining('T99-NGW-261217-003'), findsOneWidget);

    api.daftarHariIni.insert(0, _trx(4));
    await t.tap(find.text('Muat ulang'));
    await t.pumpAndSettle();
    expect(find.textContaining('T99-NGW-261217-004'), findsOneWidget);

    // Penjualan dari antrean tersimpan saat tab ini terbuka → daftar ikut segar.
    await t.runAsync(() => wadah.read(antreanProvider).kirimSekarang(ItemKirim(kunci: 'k5', isi: {}, keranjang: {})));
    await t.pumpAndSettle();
    expect(find.textContaining('T99-NGW-261217-005'), findsOneWidget);
  });

  testWidgets('cetak ulang dari Transaksi hari ini ditandai ulang', (t) async {
    await pasang(t, const LayarKas());
    await t.tap(find.text('Transaksi hari ini'));
    await t.pumpAndSettle();
    await t.tap(find.text('Cetak ulang'));
    await t.pumpAndSettle();
    expect(api.panggilan, ['cetakulang:1']);
    expect(struk.catatan, ['cetak:T99-NGW-261217-001:true']);
  });

  testWidgets('stok: stok per lokasi/ED, ajukan harga, cetak label, pengajuan saya', (t) async {
    await pasang(t, const LayarStok());
    await t.enterText(find.byType(TextField).first, 'decis');
    await t.pump();
    await t.tap(find.text('Decis 100 ml'));
    await t.pumpAndSettle();
    expect(find.textContaining('Cabang Ngawi (cabang ini)'), findsNothing, reason: 'lokasi perangkat belum diketahui di test');
    expect(find.text('Cabang Ngawi'), findsOneWidget);
    expect(find.textContaining('ED 12-01-2027'), findsOneWidget);
    expect(find.text('Cabang Madiun'), findsOneWidget);
    expect(find.textContaining('SJ-261217-'), findsNothing, reason: 'dalam perjalanan hanya untuk cabang perangkat ini (belum diketahui di test)');

    await t.tap(find.text('Ajukan perubahan harga'));
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextField, 'Harga baru'), '36000');
    await t.enterText(find.widgetWithText(TextField, 'Alasan (mis. toko sebelah jual lebih murah)'), 'saingan');
    await t.pump();
    await t.tap(find.text('Kirim pengajuan'));
    await t.pumpAndSettle();
    expect(api.panggilan, ['ajukan:10:eceran:36000:saingan:null']);

    await t.tap(find.text('Cetak label'));
    await t.pumpAndSettle();
    await t.tap(find.byIcon(Icons.add));
    await t.pump();
    await t.tap(find.text('Cetak'));
    await t.pumpAndSettle();
    expect(struk.catatan, ['label:Decis 100 ml (botol):8990000010010:38000:2']);

    await t.tap(find.text('Pengajuan saya'));
    await t.pumpAndSettle();
    expect(find.textContaining('Decis (botol)'), findsOneWidget);
    expect(find.text('Ditolak'), findsOneWidget);
    expect(find.textContaining('Terlalu murah'), findsOneWidget);
  });
}
