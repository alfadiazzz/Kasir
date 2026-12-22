import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_gudang/pindai_kamera.dart';

class _Kamera extends MobileScannerPlatform {
  final baca = StreamController<BarcodeCapture?>.broadcast();
  var mulai = 0;
  var ditolak = false;

  @override
  Stream<BarcodeCapture?> get barcodesStream => baca.stream;
  @override
  Stream<TorchState> get torchStateStream => const Stream.empty();
  @override
  Stream<double> get zoomScaleStateStream => const Stream.empty();
  @override
  Widget buildCameraView() => const SizedBox.expand();
  @override
  Future<MobileScannerViewAttributes> start(StartOptions startOptions) async {
    mulai++;
    if (ditolak) throw const MobileScannerException(errorCode: MobileScannerErrorCode.permissionDenied);
    return const MobileScannerViewAttributes(cameraDirection: CameraFacing.back, currentTorchMode: TorchState.off, size: Size(100, 100));
  }

  @override
  Future<void> stop() async {}
  @override
  Future<void> dispose() async {}
}

void main() {
  late _Kamera kamera;
  late List<String> hasil;
  setUp(() {
    MobileScannerPlatform.instance = kamera = _Kamera();
    hasil = [];
    BunyiPda.aktif = false;
  });

  Future<void> pasang(WidgetTester t) async {
    await t.pumpWidget(MaterialApp(theme: TemaTani.buat(), home: Scaffold(body: KolomScan(kamera: pindaiKamera, onScan: hasil.add))));
    await t.pumpAndSettle();
  }

  void lihat(List<Barcode> b) => kamera.baca.add(BarcodeCapture(barcodes: b));

  // Harus test pertama: paket kamera menyimpan kunci sesi statis yang tertinggal di zona waktu test sebelumnya.
  testWidgets('izin ditolak: pesan jelas, tanpa kode masuk', (t) async {
    kamera.ditolak = true;
    await pasang(t);
    await t.tap(find.byTooltip('Scan dengan kamera'));
    await t.pumpAndSettle();
    expect(find.textContaining('Izin kamera ditolak'), findsOneWidget);
    expect(hasil, isEmpty);
  });

  testWidgets('kamera (dan izinnya) baru dipakai saat tombolnya ditekan; hasilnya masuk sekali', (t) async {
    await pasang(t);
    expect(kamera.mulai, 0);
    await t.tap(find.byTooltip('Scan dengan kamera'));
    await t.pumpAndSettle();
    expect(kamera.mulai, 1);

    lihat(const [Barcode(rawValue: '12', format: BarcodeFormat.itf14)]); // potongan barcode: diabaikan
    await t.pump();
    expect(hasil, isEmpty);
    lihat(const [Barcode(rawValue: '8992761111014', format: BarcodeFormat.ean13)]);
    lihat(const [Barcode(rawValue: '8992761111014', format: BarcodeFormat.ean13)]);
    await t.pumpAndSettle();
    expect(hasil, ['8992761111014']);
    expect(find.byType(LayarKamera), findsNothing);
  });

  testWidgets('batal dari layar kamera tidak mengirim apa pun; scanner PDA tetap jalan', (t) async {
    await pasang(t);
    await t.tap(find.byTooltip('Scan dengan kamera'));
    await t.pumpAndSettle();
    await t.pageBack();
    await t.pumpAndSettle();
    expect(hasil, isEmpty);
    // Scanner PDA mengetik lalu Enter ke kolom yang sudah fokus, tanpa diketuk dulu.
    t.testTextInput.enterText('777');
    await t.testTextInput.receiveAction(TextInputAction.done);
    expect(hasil, ['777']);
  });
}
