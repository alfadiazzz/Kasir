import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/kerangka.dart';
import 'package:tani99_kasir/transaksi/state.dart';

KlienApi _klien() => KlienApi(alamatServer: 'https://t.test', token: PenyimpananTokenMemori());

class _ApiKasir extends ApiKasir {
  _ApiKasir() : super(_klien());

  var sinkron = 0;

  @override
  Future<Map<String, String>> pengaturan() async => {'permintaan_cek_detik': '60'};

  @override
  Future<KasAktif> kasAktif() async => const KasAktif();

  @override
  Future<HalamanKatalog> halamanKatalog({String? sejak, int? setelah, int batas = 1000}) async {
    sinkron++;
    return const HalamanKatalog(waktuServer: 'w', penuh: true, jumlahProduk: 0, jumlahSatuan: 0, produk: [], dihapus: []);
  }
}

class _ApiGudang extends ApiGudang {
  _ApiGudang() : super(_klien());

  final status = {1: 'menunggu', 2: 'menunggu', 3: 'disetujui'};
  final panggilan = <String>[];
  GalatApi? galat;

  PermintaanBarang _p(int id) => PermintaanBarang.dariJson({
        'id': id, 'lokasi': {'id': id + 1, 'kode': 'C$id', 'nama': 'Cabang $id'}, 'status': status[id], 'dibuat_oleh': 'Rudi', 'dibuat_pada': '2026-12-27T08:15:00+07:00',
        'diputuskan_oleh': id == 3 ? 'Sari' : null, 'bisa_dikembalikan': status[id] == 'disetujui',
        'baris': [
          {'id': id * 10, 'produk_id': 5, 'nama': 'Urea 50 kg', 'satuan': 'sak', 'jumlah': '10.000', 'jumlah_disetujui': id == 3 ? '6.000' : null, 'faktor': '1.000',
            'satuan_dasar': 'sak', 'stok_cabang': '2.000', 'sisa_pusat': '40.000'},
        ],
      });

  @override
  Future<int> jumlahPermintaanMenunggu() async => status.values.where((s) => s == 'menunggu').length;

  @override
  Future<List<PermintaanBarang>> daftarPermintaan({String? status}) async => [for (final id in this.status.keys.toList().reversed) _p(id)];

  @override
  Future<PermintaanBarang> permintaan(int id) async => _p(id);

  @override
  Future<void> setujuiPermintaan(int id, List<Map<String, dynamic>> baris) async {
    if (galat != null) throw galat!;
    panggilan.add('setujui:$id:${baris.single}');
    status[id] = 'disetujui';
  }

  @override
  Future<void> tolakPermintaan(int id, {required String alasan}) async {
    panggilan.add('tolak:$id:$alasan');
    status[id] = 'ditolak';
  }

  @override
  Future<void> kembalikanPermintaan(int id, {required String catatan}) async {
    panggilan.add('kembali:$id:$catatan');
    status[id] = 'menunggu';
  }
}

Future<(_ApiGudang, _ApiKasir)> _pasang(WidgetTester t, {bool pusat = true}) async {
  t.view.physicalSize = const Size(1366, 768);
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
  final gudang = _ApiGudang();
  final kasir = _ApiKasir();
  final lokasi = pusat
      ? const Lokasi(id: 1, kode: 'PST', nama: 'Gudang Pusat', jenis: 'pusat', namaToko: 'Toko Pusat')
      : const Lokasi(id: 2, kode: 'NGW', nama: 'Cabang Ngawi', jenis: 'cabang');
  await t.pumpWidget(ProviderScope(
    overrides: [
      koneksiProvider.overrideWithValue(const AsyncData(true)),
      apiGudangProvider.overrideWithValue(gudang),
      apiKasirProvider.overrideWithValue(kasir),
      penyimpananProvider.overrideWithValue(PenyimpananMemori()),
    ],
    child: MaterialApp(
      theme: TemaTani.buat(),
      home: KerangkaKasir(
        sesi: StatusSesi(
          tahap: TahapSesi.masuk,
          perangkat: InfoPerangkat(id: 1, nama: 'Kasir 1', jenis: 'kasir', lokasi: lokasi),
          pengguna: Pengguna(id: 5, nama: 'Rina', peran: 'staf', peranLabel: 'Staf operasional', lokasi: lokasi),
        ),
      ),
    ),
  ));
  await t.pump();
  await t.pump();
  return (gudang, kasir);
}

Future<void> _bukaMenu(WidgetTester t) async {
  await t.tap(find.text('Permintaan'));
  await t.pump();
  await t.pump();
  await t.pump();
}

void main() {
  testWidgets('kasir cabang tidak punya menu Permintaan', (t) async {
    await _pasang(t, pusat: false);
    expect(find.text('Permintaan'), findsNothing);
  });

  testWidgets('toko pusat: angka menunggu, setujui dengan F12, lalu katalog disinkron ulang', (t) async {
    final (gudang, kasir) = await _pasang(t);
    expect(find.textContaining('Kasir: Rina · Toko Pusat'), findsOneWidget);
    expect(find.descendant(of: find.byType(Badge), matching: find.text('2')), findsOneWidget);

    await _bukaMenu(t);
    expect(find.text('MENUNGGU (2)'), findsOneWidget);
    expect(find.byKey(const Key('setujui-10')), findsOneWidget, reason: 'yang paling lama menunggu langsung terbuka');
    final sebelum = kasir.sinkron;
    await t.enterText(find.byKey(const Key('setujui-10')), '6');
    await t.sendKeyEvent(LogicalKeyboardKey.f12);
    await t.pump();
    await t.pump();
    await t.pump();
    expect(gudang.panggilan, ['setujui:1:{id: 10, jumlah: 6.000}']);
    expect(kasir.sinkron, sebelum + 1);
    expect(find.text('MENUNGGU (1)'), findsOneWidget);
    expect(find.byKey(const Key('setujui-20')), findsOneWidget, reason: 'lanjut ke permintaan berikutnya');
  });

  testWidgets('koneksi putus saat menyetujui: isian tidak hilang', (t) async {
    final (gudang, _) = await _pasang(t);
    await _bukaMenu(t);
    gudang.galat = GalatApi('Koneksi terputus.', terputus: true);
    await t.enterText(find.byKey(const Key('setujui-10')), '6');
    await t.pump();
    await t.tap(find.text('SETUJUI  F12'));
    await t.pump();
    await t.pump();
    expect(find.text('Koneksi terputus.'), findsOneWidget);
    expect(t.widget<TextField>(find.byKey(const Key('setujui-10'))).controller!.text, '6');
  });

  testWidgets('tolak wajib alasan; persetujuan di riwayat bisa ditarik', (t) async {
    final (gudang, _) = await _pasang(t);
    await _bukaMenu(t);
    await t.tap(find.text('Tolak'));
    await t.pumpAndSettle();
    final tombol = find.descendant(of: find.byType(AlertDialog), matching: find.widgetWithText(FilledButton, 'Tolak'));
    expect(t.widget<FilledButton>(tombol).onPressed, isNull);
    await t.enterText(find.descendant(of: find.byType(AlertDialog), matching: find.byType(TextField)), 'Stok habis');
    await t.pump();
    await t.tap(tombol);
    await t.pumpAndSettle();

    await t.tap(find.byKey(const ValueKey('permintaan-3')));
    await t.pump();
    expect(find.text('Urea 50 kg diminta 10, disetujui 6 sak'), findsOneWidget);
    await t.tap(find.text('Tarik persetujuan'));
    await t.pumpAndSettle();
    await t.enterText(find.descendant(of: find.byType(AlertDialog), matching: find.byType(TextField)), 'Salah jumlah');
    await t.pump();
    await t.tap(find.text('Tarik'));
    await t.pumpAndSettle();
    expect(gudang.panggilan, ['tolak:1:Stok habis', 'kembali:3:Salah jumlah']);
  });

  testWidgets('permintaan baru masuk tidak menghapus isian yang sedang dikerjakan', (t) async {
    final (gudang, _) = await _pasang(t);
    await _bukaMenu(t);
    await t.enterText(find.byKey(const Key('setujui-10')), '7');
    gudang.status[4] = 'menunggu';
    await t.pump(const Duration(seconds: 61));
    await t.pump();
    await t.pump();
    expect(find.text('MENUNGGU (3)'), findsOneWidget);
    expect(t.widget<TextField>(find.byKey(const Key('setujui-10'))).controller!.text, '7');
  });
}
