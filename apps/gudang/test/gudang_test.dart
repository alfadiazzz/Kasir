import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_gudang/layar/barang_masuk.dart';
import 'package:tani99_gudang/layar/kirim.dart';
import 'package:tani99_gudang/layar/terima.dart';

ProdukGudang _decis() => ProdukGudang.dariJson({
      'id': 3, 'nama': 'Decis 25 EC', 'status': 'aktif', 'punya_kedaluwarsa': true,
      'satuan': [
        {'id': 30, 'nama': 'botol', 'faktor': '1.000', 'barcode': '111'},
        {'id': 31, 'nama': 'dus', 'faktor': '12.000', 'barcode': '222'},
      ],
    });

ProdukGudang _urea() => ProdukGudang.dariJson({
      'id': 4, 'nama': 'Urea 50 kg', 'status': 'aktif', 'punya_kedaluwarsa': false,
      'satuan': [{'id': 40, 'nama': 'sak', 'faktor': '1.000', 'barcode': '333'}],
    });

Map<String, dynamic> _sj({String status = 'dikirim'}) => {
      'id': 7, 'nomor': 'SJ-261218-007', 'arah': 'kirim', 'status': status, 'ada_selisih': false, 'selisih_dicek': false,
      'asal': {'id': 1, 'kode': 'PST', 'nama': 'Gudang Pusat'}, 'tujuan': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi'},
      'baris': [
        {'produk_id': 3, 'nama': 'Decis 25 EC', 'satuan_produk_id': 30, 'satuan': 'botol', 'faktor': '1.000', 'satuan_dasar': 'botol',
         'jumlah_rencana': '24.000', 'dikirim_dasar': '24.000', 'rusak_dasar': '0.000', 'batch': [{'tgl_kedaluwarsa': '2027-03-31', 'jumlah_dasar': '24.000'}]},
        {'produk_id': 4, 'nama': 'Urea 50 kg', 'satuan_produk_id': 40, 'satuan': 'sak', 'faktor': '1.000', 'satuan_dasar': 'sak',
         'jumlah_rencana': '2.000', 'dikirim_dasar': '2.000', 'rusak_dasar': '0.000', 'batch': []},
      ],
    };

class _ApiPalsu extends ApiGudang {
  _ApiPalsu() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  final dikirim = <String, dynamic>{};

  @override
  Future<List<SuratJalan>> daftarSuratJalan({String? status, String? arah, bool selisih = false, String? tanggal}) async => [];

  @override
  Future<List<PermintaanBarang>> daftarPermintaan({String? status}) async {
    dikirim['status'] = status;
    return [
      PermintaanBarang.dariJson({
        'id': 5, 'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'Cabang Ngawi'}, 'status': 'disetujui', 'dibuat_oleh': 'Rina', 'diputuskan_oleh': 'Sari', 'bisa_dikembalikan': true,
        'baris': [{'id': 1, 'produk_id': 4, 'nama': 'Urea 50 kg', 'satuan': 'sak', 'jumlah': '10.000', 'jumlah_disetujui': '6.000'}],
      }),
    ];
  }

  @override
  Future<void> kembalikanPermintaan(int id, {required String catatan}) async => dikirim['kembali'] = (id, catatan);

  final kunci = <String>[];
  var gagal = false;

  @override
  Future<HasilScan?> scan(String kode) async => switch (kode) {
        '111' => HasilScan(_decis(), _decis().satuan[0]),
        '222' => HasilScan(_decis(), _decis().satuan[1]),
        '333' => HasilScan(_urea(), _urea().satuan[0]),
        _ => null,
      };

  @override
  Future<SuratJalan> suratJalan(int id) async => SuratJalan.dariJson(_sj());

  @override
  Future<SuratJalan> terimaSuratJalan(int id, List<Map<String, dynamic>> baris, {required String kunci}) async {
    dikirim['terima'] = baris;
    return SuratJalan.dariJson(_sj(status: 'diterima'));
  }

  @override
  Future<SuratJalan> kirimSuratJalan(int id, List<Map<String, dynamic>> baris, {required String kunci}) async {
    dikirim['kirim'] = baris;
    return SuratJalan.dariJson(_sj());
  }

  @override
  Future<Penerimaan> simpanPenerimaan(Map<String, dynamic> isi, {required String kunci}) async {
    this.kunci.add(kunci);
    if (gagal) throw GalatApi('Koneksi terputus.', terputus: true);
    dikirim['masuk'] = isi;
    return Penerimaan.dariJson({'id': 1, 'nomor': 'PB-261218-001', 'no_faktur': isi['no_faktur'], 'status': 'selesai', 'supplier': {'id': 1, 'nama': 'PT A'}, 'baris': []});
  }
}

class _Sesi extends PengelolaSesi {
  _Sesi(this.perangkat);

  final InfoPerangkat perangkat;

  @override
  StatusSesi build() => StatusSesi(tahap: TahapSesi.masuk, perangkat: perangkat);
}

Future<_ApiPalsu> _pasang(WidgetTester t, Widget layar, {InfoPerangkat? perangkat}) async {
  t.view.physicalSize = const Size(480, 900);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _ApiPalsu();
  await t.pumpWidget(ProviderScope(
    overrides: [apiGudangProvider.overrideWithValue(api), koneksiProvider.overrideWithValue(const AsyncData(true)), if (perangkat != null) sesiProvider.overrideWith(() => _Sesi(perangkat))],
    child: MaterialApp(theme: TemaTani.buat(skala: SkalaTani.pda), home: layar),
  ));
  await t.pumpAndSettle();
  return api;
}

Future<void> _scan(WidgetTester t, String kode) async {
  await t.enterText(find.byKey(const Key('kolom-scan')), kode);
  await t.testTextInput.receiveAction(TextInputAction.done);
  await t.pumpAndSettle();
}

void main() {
  setUp(() => BunyiPda.aktif = false);

  testWidgets('terima: scan dus dihitung dalam satuan dasar, selisih di atas dan wajib alasan', (t) async {
    final api = await _pasang(t, const LayarTerima(suratJalanId: 7));
    expect(find.text('2 jenis · 0 sudah cocok'), findsOneWidget);
    await _scan(t, '222'); // 1 dus = 12 botol
    await _scan(t, '222');
    await _scan(t, '333');
    await _scan(t, '333');
    expect(find.textContaining('dikirim 24 · diterima 24'), findsOneWidget);
    expect(find.text('2 jenis · 2 sudah cocok'), findsOneWidget);
    await _scan(t, '333'); // urea lebih 1 → selisih, naik ke atas
    expect(find.text('Catat alasan selisih'), findsOneWidget);

    await t.tap(find.text('SELESAI & SIMPAN'));
    await t.pumpAndSettle();
    expect(api.dikirim['terima'], isNull, reason: 'ditolak karena alasan selisih belum dicatat');

    await t.tap(find.text('Catat alasan selisih'));
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextField, 'Alasan selisih (kurang / lebih / rusak)'), 'Lebih 1 sak');
    await t.tap(find.text('Simpan catatan'));
    await t.pumpAndSettle();
    await t.tap(find.text('SELESAI & SIMPAN'));
    await t.pumpAndSettle();
    expect(find.text('1 barang selisih'), findsOneWidget);
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    expect(api.dikirim['terima'], [
      {'produk_id': 3, 'baik': '24.000'},
      {'produk_id': 4, 'baik': '3.000', 'alasan': 'Lebih 1 sak'},
    ]);
  });

  testWidgets('kirim: scan menambah jumlah, tanda beda dari rencana, lalu kirim', (t) async {
    final api = await _pasang(t, const LayarKirim(suratJalanId: 7));
    await _scan(t, '111');
    await _scan(t, '111');
    expect(find.textContaining('Rencana 24 botol — beda'), findsOneWidget);
    await _scan(t, '999');
    expect(find.text('Barcode 999 belum terdaftar.'), findsOneWidget);
    await t.tap(find.text('KIRIM (1)'));
    await t.pumpAndSettle();
    expect(find.text('1 barang rencana tidak ikut'), findsOneWidget);
    await t.tap(find.text('Kirim'));
    await t.pumpAndSettle();
    expect(api.dikirim['kirim'], [
      {'satuan_produk_id': 30, 'jumlah': '2.000'},
    ]);
  });

  testWidgets('barang masuk: ED wajib, isian tetap saat gagal dan kunci dipakai ulang', (t) async {
    final api = _ApiPalsu()..gagal = true;
    final c = ProviderContainer(overrides: [apiGudangProvider.overrideWithValue(api)]);
    addTearDown(c.dispose);
    final d = c.read(drafMasukProvider)
      ..supplier = const Supplier(id: 1, nama: 'PT A')
      ..noFaktur = 'F-9';
    t.view.physicalSize = const Size(480, 900);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    await t.pumpWidget(UncontrolledProviderScope(
      container: c,
      child: MaterialApp(theme: TemaTani.buat(skala: SkalaTani.pda), home: const LayarBarangMasuk()),
    ));
    await _scan(t, '222');
    expect(find.text('Isi tanggal kedaluwarsa dulu'), findsOneWidget);
    await t.tap(find.text('Pilih tanggal kedaluwarsa'));
    await t.pumpAndSettle();
    await t.tap(find.text('Jun'));
    await t.tap(find.text('Pilih'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField).last, '360.000');
    await t.tap(find.text('Masukkan ke daftar'));
    await t.pumpAndSettle();
    expect(find.textContaining('1 dus · ED 06/'), findsOneWidget);

    await t.tap(find.text('SIMPAN SEMUA (1)'));
    await t.pumpAndSettle();
    await t.tap(find.text('Simpan semua'));
    await t.pumpAndSettle();
    expect(d.baris, hasLength(1), reason: 'koneksi putus tidak menghapus isian');

    api.gagal = false;
    await t.tap(find.text('SIMPAN SEMUA (1)'));
    await t.pumpAndSettle();
    await t.tap(find.text('Simpan semua'));
    await t.pumpAndSettle();
    expect(api.kunci.toSet(), hasLength(1), reason: 'kirim ulang memakai Idempotency-Key yang sama');
    final baris = (api.dikirim['masuk']['baris'] as List).single as Map;
    expect([baris['satuan_produk_id'], baris['jumlah'], baris['harga_beli_satuan']], [31, '1.000', 360000]);
    expect((baris['tgl_kedaluwarsa'] as String).substring(5), '06-30');
    expect(d.baris, isEmpty);
  });

  testWidgets('pusat: hanya permintaan disetujui, bisa dikembalikan ke Toko Pusat', (t) async {
    final api = await _pasang(t, const LayarDaftarKirim(), perangkat: const InfoPerangkat(id: 1, nama: 'PDA', jenis: 'gudang', lokasi: Lokasi(id: 1, kode: 'PST', nama: 'Gudang Pusat', jenis: 'pusat')));
    await t.pumpAndSettle();
    expect(api.dikirim['status'], 'disetujui');
    expect(find.text('• Urea 50 kg diminta 10, disetujui 6 sak'), findsOneWidget);
    expect(find.text('Disetujui Sari'), findsOneWidget);
    await t.tap(find.text('Kembalikan ke Toko Pusat'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField), 'Sak basah');
    await t.pump();
    await t.tap(find.widgetWithText(FilledButton, 'Kembalikan'));
    await t.pumpAndSettle();
    expect(api.dikirim['kembali'], (5, 'Sak basah'));
  });
}
