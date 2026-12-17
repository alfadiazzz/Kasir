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
    Widget tombol(
      String label, {
      VoidCallback? aksi,
      IconData? ikon,
      String? semantik,
      bool aksenSekunder = false,
    }) =>
        Padding(
          padding: const EdgeInsets.all(6),
          child: SizedBox(
            width: 80,
            height: 60,
            child: OutlinedButton(
              onPressed: widget.sibuk ? null : aksi,
              style: OutlinedButton.styleFrom(
                backgroundColor: aksenSekunder ? WarnaTani.putih : WarnaTani.krem50,
                foregroundColor: aksenSekunder ? WarnaTani.arang600 : WarnaTani.arang900,
                side: const BorderSide(color: WarnaTani.arang300),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusInput)),
                padding: EdgeInsets.zero,
                textStyle: TextStyle(fontSize: aksenSekunder ? 14 : 22, fontWeight: FontWeight.w700),
              ),
              child: ikon != null ? Icon(ikon, size: 22, semanticLabel: semantik) : Text(label),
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
              final aktif = i == _pin.length && !widget.sibuk;
              return Container(
                key: ValueKey('titik-$i'),
                margin: const EdgeInsets.symmetric(horizontal: 5),
                width: 44,
                height: 50,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: terisi ? WarnaTani.krem50 : WarnaTani.putih,
                  borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
                  border: Border.all(
                    color: aktif ? WarnaTani.daun700 : WarnaTani.arang300,
                    width: aktif ? 2 : 1,
                  ),
                ),
                child: terisi
                    ? Container(
                        width: 10,
                        height: 10,
                        decoration: const BoxDecoration(shape: BoxShape.circle, color: WarnaTani.arang900),
                      )
                    : null,
              );
            }),
          ),
        ),
        const SizedBox(height: 20),
        for (final baris in const [['1', '2', '3'], ['4', '5', '6'], ['7', '8', '9']])
          Row(mainAxisSize: MainAxisSize.min, children: [for (final d in baris) tombol(d, aksi: () => _tekan(d))]),
        Row(mainAxisSize: MainAxisSize.min, children: [
          tombol(
            'Ulang',
            aksi: _pin.isEmpty ? null : () => setState(() => _pin = ''),
            aksenSekunder: true,
          ),
          tombol('0', aksi: () => _tekan('0')),
          tombol('', aksi: _hapus, ikon: LucideIcons.delete, semantik: 'Hapus satu digit', aksenSekunder: true),
        ]),
      ]),
    );
  }
}
