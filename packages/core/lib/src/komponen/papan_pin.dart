import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../tema/warna.dart';

/// Papan PIN 6 digit. Bisa diketuk (HP/PDA) atau diketik dengan keyboard (komputer kasir):
/// angka 0–9, Backspace untuk hapus, Esc untuk kosongkan. Otomatis mengirim setelah 6 digit.
class PapanPin extends StatefulWidget {
  const PapanPin({super.key, required this.saatLengkap, this.panjang = 6, this.sibuk = false});

  final Future<void> Function(String pin) saatLengkap;
  final int panjang;
  final bool sibuk;

  @override
  State<PapanPin> createState() => _PapanPinState();
}

class _PapanPinState extends State<PapanPin> {
  String _pin = '';
  final _fokus = FocusNode(debugLabel: 'papan-pin');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _fokus.requestFocus());
  }

  @override
  void dispose() {
    _fokus.dispose();
    super.dispose();
  }

  Future<void> _tekan(String digit) async {
    if (widget.sibuk || _pin.length >= widget.panjang) return;
    setState(() => _pin += digit);
    if (_pin.length == widget.panjang) {
      final pin = _pin;
      await widget.saatLengkap(pin);
      if (mounted) setState(() => _pin = '');
    }
  }

  void _hapus() {
    if (_pin.isNotEmpty) setState(() => _pin = _pin.substring(0, _pin.length - 1));
  }

  KeyEventResult _tombol(FocusNode _, KeyEvent e) {
    if (e is! KeyDownEvent) return KeyEventResult.ignored;
    final c = e.character;
    if (c != null && RegExp(r'^\d$').hasMatch(c)) {
      _tekan(c);
      return KeyEventResult.handled;
    }
    if (e.logicalKey == LogicalKeyboardKey.backspace) {
      _hapus();
      return KeyEventResult.handled;
    }
    if (e.logicalKey == LogicalKeyboardKey.escape) {
      setState(() => _pin = '');
      return KeyEventResult.handled;
    }
    return KeyEventResult.ignored;
  }

  @override
  Widget build(BuildContext context) {
    Widget tombol(String label, {VoidCallback? aksi, IconData? ikon, String? semantik}) => Padding(
          padding: const EdgeInsets.all(6),
          child: SizedBox(
            width: 76,
            height: 64,
            child: OutlinedButton(
              onPressed: widget.sibuk ? null : aksi,
              style: OutlinedButton.styleFrom(
                backgroundColor: WarnaTani.putih,
                padding: EdgeInsets.zero,
                textStyle: const TextStyle(fontSize: 24, fontWeight: FontWeight.w600),
              ),
              child: ikon != null ? Icon(ikon, semanticLabel: semantik) : Text(label),
            ),
          ),
        );

    return Focus(
      focusNode: _fokus,
      onKeyEvent: _tombol,
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Semantics(
          label: 'PIN, ${_pin.length} dari ${widget.panjang} digit terisi',
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: List.generate(widget.panjang, (i) {
              final terisi = i < _pin.length;
              return Container(
                key: ValueKey('titik-$i'),
                margin: const EdgeInsets.symmetric(horizontal: 8),
                width: 16,
                height: 16,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: terisi ? WarnaTani.daun700 : Colors.transparent,
                  border: Border.all(color: terisi ? WarnaTani.daun700 : WarnaTani.arang300, width: 2),
                ),
              );
            }),
          ),
        ),
        const SizedBox(height: 24),
        for (final baris in const [['1', '2', '3'], ['4', '5', '6'], ['7', '8', '9']])
          Row(mainAxisSize: MainAxisSize.min, children: [for (final d in baris) tombol(d, aksi: () => _tekan(d))]),
        Row(mainAxisSize: MainAxisSize.min, children: [
          const SizedBox(width: 88),
          tombol('0', aksi: () => _tekan('0')),
          tombol('', aksi: _hapus, ikon: LucideIcons.delete, semantik: 'Hapus satu digit'),
        ]),
      ]),
    );
  }
}
