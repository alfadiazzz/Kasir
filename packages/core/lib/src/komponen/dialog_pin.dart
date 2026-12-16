import 'package:material_ui/material_ui.dart';

import 'papan_pin.dart';

/// Dialog minta PIN (otorisasi Owner/Admin). Mengembalikan PIN 6 digit, atau null kalau dibatalkan.
/// PIN hanya dikirim ke server lewat `ApiKasir.mintaOtorisasi`; tidak disimpan.
abstract final class DialogPin {
  static Future<String?> tampil(BuildContext context, {required String judul, String? keterangan, String? galat}) => showDialog<String>(
        context: context,
        barrierDismissible: false,
        builder: (c) => AlertDialog(
          title: Text(judul),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            if (keterangan != null) Padding(padding: const EdgeInsets.only(bottom: 16), child: Text(keterangan, textAlign: TextAlign.center)),
            if (galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(galat, style: TextStyle(color: Theme.of(c).colorScheme.error, fontWeight: FontWeight.w600))),
            PapanPin(saatLengkap: (pin) async => Navigator.of(c).pop(pin)),
          ]),
          actions: [TextButton(onPressed: () => Navigator.of(c).pop(), child: const Text('Batal'))],
        ),
      );
}
