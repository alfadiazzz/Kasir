import 'package:material_ui/material_ui.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:tani99_core/tani99_core.dart';

import 'umum.dart';

/// Membaca satu barcode dengan kamera HP. Izin kamera baru diminta Android saat layar ini terbuka.
Future<String?> pindaiKamera(BuildContext context) => Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => const LayarKamera()));

class LayarKamera extends StatefulWidget {
  const LayarKamera({super.key});

  @override
  State<LayarKamera> createState() => _LayarKameraState();
}

class _LayarKameraState extends State<LayarKamera> {
  /// Jenis barcode barang dan label rak. ITF dan Codabar tidak dipakai karena mudah salah baca kalau hanya sebagian yang terlihat.
  static const _jenis = {
    BarcodeFormat.ean13,
    BarcodeFormat.ean8,
    BarcodeFormat.upcA,
    BarcodeFormat.upcE,
    BarcodeFormat.code128,
    BarcodeFormat.code39,
    BarcodeFormat.qrCode,
  };

  var _selesai = false;

  void _terbaca(BarcodeCapture hasil) {
    final kode = hasil.barcodes.where((b) => _jenis.contains(b.format)).map((b) => b.rawValue?.trim() ?? '').where((k) => k.isNotEmpty).firstOrNull;
    if (kode == null || _selesai || !mounted) return;
    _selesai = true; // kamera bisa membaca beberapa kali sebelum layar tertutup
    Navigator.of(context).pop(kode);
  }

  @override
  Widget build(BuildContext context) => LayarPda(
        judul: 'Scan dengan kamera',
        isi: Column(children: [
          Expanded(child: MobileScanner(onDetect: _terbaca, errorBuilder: (_, e) => StatusKosong(pesan: _pesan(e)))),
          const Padding(padding: EdgeInsets.all(16), child: Text('Arahkan kamera ke satu barcode sampai terbaca.')),
        ]),
      );

  static String _pesan(MobileScannerException e) => switch (e.errorCode) {
        MobileScannerErrorCode.permissionDenied => 'Izin kamera ditolak. Buka Pengaturan HP → Aplikasi → Tani 99 Gudang → Izin, lalu izinkan Kamera.',
        MobileScannerErrorCode.unsupported => 'Perangkat ini tidak punya kamera yang bisa dipakai. Pakai scanner atau ketik kodenya.',
        _ => 'Kamera tidak bisa dibuka. Tutup layar ini lalu coba lagi.',
      };
}
