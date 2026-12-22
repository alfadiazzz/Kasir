import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Kolom angka Rupiah bulat. Menampilkan pemisah ribuan saat diketik; [saatUbah] menerima nilai int (0 bila kosong).
class KolomRupiah extends StatefulWidget {
  const KolomRupiah({super.key, required this.label, required this.saatUbah, this.awal = 0, this.autofocus = false, this.saatKirim});

  final String label;
  final int awal;
  final bool autofocus;
  final ValueChanged<int> saatUbah;
  final VoidCallback? saatKirim;

  @override
  State<KolomRupiah> createState() => KolomRupiahState();
}

class KolomRupiahState extends State<KolomRupiah> {
  late final TextEditingController _c = TextEditingController(text: widget.awal > 0 ? FormatTani.ribuan(widget.awal) : '');
  final _fokus = FocusNode();

  /// Dipanggil tombol "Uang pas"/nominal cepat. Fokus dikembalikan ke kolom: di Windows klik tombol melepas
  /// fokus kolom, sehingga Enter berikutnya tidak menyelesaikan pembayaran.
  void aturNilai(int n) {
    _c.text = n > 0 ? FormatTani.ribuan(n) : '';
    _c.selection = TextSelection.collapsed(offset: _c.text.length);
    widget.saatUbah(n);
    _fokus.requestFocus();
  }

  @override
  void dispose() {
    _fokus.dispose();
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TextField(
        controller: _c,
        focusNode: _fokus,
        autofocus: widget.autofocus,
        keyboardType: TextInputType.number,
        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
        decoration: InputDecoration(labelText: widget.label, prefixText: 'Rp'),
        style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w600),
        textAlign: TextAlign.right,
        onChanged: (t) {
          final n = FormatTani.bacaRupiah(t) ?? 0;
          final f = n > 0 ? FormatTani.ribuan(n) : '';
          if (f != t) {
            _c.value = TextEditingValue(text: f, selection: TextSelection.collapsed(offset: f.length));
          }
          widget.saatUbah(n);
        },
        onSubmitted: (_) => widget.saatKirim?.call(),
      );
}
