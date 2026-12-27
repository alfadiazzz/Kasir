import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'state.dart';

/// Jumlah untuk barang curah (kg/liter), mis. "2,5". Mengembalikan format server "2.500".
Future<String?> dialogJumlah(BuildContext context, {required String nama, required String satuan, String awal = ''}) {
  final c = TextEditingController(text: awal);
  String? galat;
  return showDialog<String>(
    context: context,
    builder: (_) => StatefulBuilder(
      builder: (context, setS) {
        void ok() {
          final j = FormatTani.bacaJumlah(c.text);
          if (j == null || j == '0.000') {
            setS(() => galat = 'Isi jumlah lebih dari 0, mis. 2,5');
            return;
          }
          // Scan barang berikutnya saat dialog terbuka jangan diterima sebagai jumlah.
          if (FormatTani.sepertiBarcode(c.text)) {
            c.clear();
            setS(() => galat = 'Itu seperti barcode, bukan jumlah. Isi jumlah barang ini dulu.');
            return;
          }
          Navigator.of(context).pop(j);
        }

        return AlertDialog(
          title: Text(nama),
          content: TextField(
            controller: c,
            autofocus: true,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]'))],
            decoration: InputDecoration(labelText: 'Jumlah ($satuan)', errorText: galat),
            // Kosong: setelah Enter dari scanner isian tetap fokus, siap diketik.
            onEditingComplete: () {},
            onSubmitted: (_) => ok(),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal  Esc')),
            FilledButton(onPressed: ok, child: const Text('OK  Enter')),
          ],
        );
      },
    ),
  );
}

/// Konfirmasi dengan Enter = ya, Esc = tidak (desain §3.2).
Future<bool> konfirmasi(BuildContext context, String judul, {String? isi, String ya = 'Ya'}) async {
  final r = await showDialog<bool>(
    context: context,
    builder: (c) => CallbackShortcuts(
      bindings: {const SingleActivator(LogicalKeyboardKey.enter): () => Navigator.of(c).pop(true)},
      child: Focus(
        autofocus: true,
        child: AlertDialog(
          title: Text(judul),
          content: isi == null ? null : Text(isi),
          actions: [
            TextButton(onPressed: () => Navigator.of(c).pop(false), child: const Text('Batal  Esc')),
            FilledButton(onPressed: () => Navigator.of(c).pop(true), child: Text('$ya  Enter')),
          ],
        ),
      ),
    ),
  );
  return r ?? false;
}

/// Shift+F6: daftar transaksi ditahan. Mengembalikan yang dipilih.
Future<Tahanan?> dialogTahanan(BuildContext context, List<Tahanan> daftar) => showDialog<Tahanan>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Transaksi ditahan'),
        content: SizedBox(
          width: 460,
          child: daftar.isEmpty
              ? const Padding(padding: EdgeInsets.all(16), child: Text('Tidak ada transaksi yang ditahan.'))
              : ListView(shrinkWrap: true, children: [
                  for (final t in daftar)
                    ListTile(
                      title: Text(t.nama),
                      subtitle: Text('${t.waktu.hour.toString().padLeft(2, '0')}:${t.waktu.minute.toString().padLeft(2, '0')} · ${(t.keranjang['baris'] as List).length} baris'),
                      onTap: () => Navigator.of(c).pop(t),
                    ),
                ]),
        ),
        actions: [TextButton(onPressed: () => Navigator.of(c).pop(), child: const Text('Tutup  Esc'))],
      ),
    );
