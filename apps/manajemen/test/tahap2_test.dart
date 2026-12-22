import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_manajemen/layar/pelanggan.dart';
import 'package:tani99_manajemen/layar/persetujuan.dart';
import 'package:tani99_manajemen/layar/rekening.dart';
import 'package:tani99_manajemen/layar/tutup_kas.dart';

Persetujuan _p(int id) => Persetujuan.dariJson({
      'id': id, 'jenis': 'harga_cabang', 'status': 'menunggu', 'lokasi': {'id': 4, 'kode': 'MDN', 'nama': 'Cabang Madiun', 'jenis': 'cabang'},
      'diminta_oleh': {'id': 8, 'nama': 'Andi'}, 'catatan': null, 'dibuat_pada': '2026-12-17T08:00:00+07:00',
      'data': {'nama_produk': 'Regent 50 SC', 'satuan': 'botol', 'tingkat': 'langganan', 'harga_lama': 50000, 'harga_baru': 48000, 'alasan': 'Pelanggan minta murah', 'berlaku_sampai': null},
    });

class _Api extends ApiKasir {
  _Api() : super(KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori()));

  final panggilan = <String>[];
  var antre = [_p(1)];
  Map<String, dynamic>? ubahPelangganIsi;

  @override
  Future<List<Persetujuan>> persetujuanMenunggu() async => List.of(antre);

  @override
  Future<void> setujui(int id, {String? catatan}) async {
    panggilan.add('setujui:$id');
    antre = [];
  }

  @override
  Future<void> tolak(int id, {String? catatan}) async {
    panggilan.add('tolak:$id:$catatan');
    antre = [];
  }

  @override
  Future<List<Pelanggan>> daftarPelanggan({String? cari}) async => const [Pelanggan(id: 3, nama: 'Pak Darmo', noHp: '0812', tingkat: 'langganan')];

  @override
  Future<(Pelanggan, List<Map<String, dynamic>>)> detailPelanggan(int id) async => (
        const Pelanggan(id: 3, nama: 'Pak Darmo', noHp: '0812', tingkat: 'langganan'),
        [
          {'id': 1, 'nomor': 'T99-NGW-1', 'lokasi': 'Cabang Ngawi', 'total': 112500, 'status': 'selesai', 'dibuat_pada': '2026-12-16T09:00:00+07:00'},
        ],
      );

  @override
  Future<Pelanggan> ubahPelanggan(int id, Map<String, dynamic> isi) async {
    ubahPelangganIsi = isi;
    return const Pelanggan(id: 3, nama: 'Pak Darmo');
  }

  @override
  Future<List<Rekening>> daftarRekening() async => const [Rekening(id: 1, bank: 'BCA', nomor: '123', atasNama: 'Tani 99')];

  @override
  Future<List<SesiKas>> daftarKas({Map<String, dynamic>? query}) async => const [
        SesiKas(id: 1, tanggal: '2026-12-16', status: 'tutup', modalAwal: 100000, uangSeharusnya: 200000, uangDihitung: 205000, selisih: 5000),
        SesiKas(id: 2, tanggal: '2026-12-16', status: 'tutup', modalAwal: 150000, uangSeharusnya: 300000, uangDihitung: 270000, selisih: -30000, selisihBesar: true),
        SesiKas(id: 3, tanggal: '2026-12-16', status: 'buka', modalAwal: 100000),
      ];
}

Future<_Api> _pasang(WidgetTester t, Widget layar) async {
  t.view.physicalSize = const Size(1200, 900);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final api = _Api();
  await t.pumpWidget(ProviderScope(overrides: [apiKasirProvider.overrideWithValue(api)], child: MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: layar))));
  await t.pumpAndSettle();
  return api;
}

void main() {
  testWidgets('Persetujuan: Owner menyetujui, kartu hilang', (t) async {
    final api = await _pasang(t, const LayarPersetujuan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'persetujuan.lihat', 'harga.putuskan'})));
    expect(find.text('Regent 50 SC (botol)'), findsOneWidget);
    await t.tap(find.text('Setujui'));
    await t.pumpAndSettle();
    await t.tap(find.widgetWithText(FilledButton, 'Setujui').last); // dialog catatan opsional
    await t.pumpAndSettle();
    expect(api.panggilan, ['setujui:1']);
    expect(find.text('Tidak ada yang menunggu persetujuan.'), findsOneWidget);
  });

  testWidgets('Persetujuan: Owner menolak dengan catatan', (t) async {
    final api = await _pasang(t, const LayarPersetujuan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'persetujuan.lihat', 'harga.putuskan'})));
    await t.tap(find.text('Tolak'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField), 'Terlalu murah');
    await t.tap(find.widgetWithText(FilledButton, 'Tolak'));
    await t.pumpAndSettle();
    expect(api.panggilan, ['tolak:1:Terlalu murah']);
  });

  testWidgets('Persetujuan: Admin hanya melihat (tanpa tombol)', (t) async {
    await _pasang(t, const LayarPersetujuan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'persetujuan.lihat'})));
    expect(find.text('Setujui'), findsNothing);
    expect(find.text('Hanya Owner yang dapat memutuskan.'), findsOneWidget);
  });

  testWidgets('Pelanggan: Admin mengubah tingkat harga dan melihat riwayat', (t) async {
    final api = await _pasang(t, const LayarPelanggan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'pelanggan.lihat', 'pelanggan.atur_tingkat'})));
    await t.tap(find.text('Pak Darmo'));
    await t.pumpAndSettle();
    expect(find.textContaining('Cabang Ngawi · Rp112.500'), findsOneWidget);
    await t.tap(find.text('Langganan').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Grosir').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    expect(api.ubahPelangganIsi!['tingkat'], 'grosir');
  });

  testWidgets('Pelanggan: tanpa hak atur tingkat, tingkat tidak ikut dikirim', (t) async {
    final api = await _pasang(t, const LayarPelanggan(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'pelanggan.lihat'})));
    await t.tap(find.text('Pak Darmo'));
    await t.pumpAndSettle();
    await t.tap(find.text('Simpan'));
    await t.pumpAndSettle();
    expect(api.ubahPelangganIsi!.containsKey('tingkat'), isFalse);
  });

  testWidgets('Rekening: Owner melihat saklar, Admin hanya badge', (t) async {
    await _pasang(t, const LayarRekening(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'rekening.lihat', 'rekening.kelola'})));
    expect(find.byType(Switch), findsOneWidget);
    expect(find.text('Tambah rekening'), findsOneWidget);
    await t.pumpWidget(const SizedBox());
    await _pasang(t, const LayarRekening(sesi: StatusSesi(tahap: TahapSesi.masuk, hak: {'rekening.lihat'})));
    expect(find.byType(Switch), findsNothing);
    expect(find.text('Aktif'), findsOneWidget);
    expect(find.text('Tambah rekening'), findsNothing);
  });

  testWidgets('Tutup kas: selisih besar merah, belum ditutup bertanda', (t) async {
    await _pasang(t, const LayarTutupKas());
    expect(find.text('Belum ditutup'), findsOneWidget);
    expect(find.text('Selisih di atas ambang'), findsOneWidget);
    final merah = t.widget<Text>(find.text('-Rp30.000'));
    expect(merah.style?.color, WarnaTani.bata600);
    final hijau = t.widget<Text>(find.text('Rp5.000'));
    expect(hijau.style?.color, WarnaTani.daun700);
  });
}
