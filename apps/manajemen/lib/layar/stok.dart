import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'barang_masuk.dart';
import 'stok_minimum.dart';
import 'surat_jalan.dart';

/// Tab Stok (Tahap 3): barang masuk, surat jalan, permintaan cabang, stok minimum.
class LayarStokMenu extends StatelessWidget {
  const LayarStokMenu({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  Widget build(BuildContext context) {
    final menu = <(IconData, String, String, String?, Widget Function())>[
      (LucideIcons.packagePlus, 'Barang masuk', 'Penerimaan dari supplier per tanggal', 'penerimaan.lihat', () => LayarBarangMasuk(sesi: sesi)),
      (LucideIcons.truck, 'Surat jalan', 'Draf, dalam perjalanan, diterima, selisih', 'suratjalan.lihat', () => LayarSuratJalan(sesi: sesi)),
      (LucideIcons.clipboardList, 'Permintaan barang', 'Permintaan dari cabang', 'permintaan.lihat', () => LayarPermintaan(sesi: sesi)),
      (LucideIcons.gauge, 'Stok minimum', 'Batas stok menipis per lokasi', 'stok.atur_minimum', () => const LayarStokMinimum()),
    ];
    return Scaffold(
      appBar: AppBar(title: const Text('Stok')),
      body: ListView(children: [
        for (final (ikon, judul, ket, hak, buka) in menu)
          if (hak == null || sesi.boleh(hak))
            ListTile(
              leading: Icon(ikon),
              title: Text(judul),
              subtitle: Text(ket),
              trailing: const Icon(LucideIcons.chevronRight),
              onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => buka())),
            ),
      ]),
    );
  }
}
