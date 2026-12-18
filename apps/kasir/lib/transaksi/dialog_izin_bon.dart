import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Menunggu Owner menyetujui bon lewat batas dari HP. Status ditanyakan tiap [jeda] (5 detik).
/// Mengembalikan id persetujuan yang disetujui, atau null kalau dibatalkan/ditolak. Keranjang tidak berubah.
class DialogIzinBon extends StatefulWidget {
  const DialogIzinBon({super.key, required this.api, required this.pelanggan, required this.bon, this.jeda = const Duration(seconds: 5)});

  final ApiKasir api;
  final Pelanggan pelanggan;
  final int bon;
  final Duration jeda;

  static Future<int?> tampil(BuildContext context, {required ApiKasir api, required Pelanggan pelanggan, required int bon, Duration jeda = const Duration(seconds: 5)}) =>
      showDialog<int>(context: context, barrierDismissible: false, builder: (_) => DialogIzinBon(api: api, pelanggan: pelanggan, bon: bon, jeda: jeda));

  @override
  State<DialogIzinBon> createState() => _DialogIzinBonState();
}

class _DialogIzinBonState extends State<DialogIzinBon> {
  int? _id;
  String? _galat;
  Timer? _timer;
  var _cek = false;

  @override
  void initState() {
    super.initState();
    _minta();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _minta() async {
    try {
      final z = await widget.api.mintaIzinBon(pelangganId: widget.pelanggan.id, bon: widget.bon);
      if (!mounted) return;
      setState(() => _id = z.id);
      _timer = Timer.periodic(widget.jeda, (_) => _periksa());
    } on GalatApi catch (e) {
      if (mounted) setState(() => _galat = e.pesan);
    }
  }

  Future<void> _periksa() async {
    if (_cek || _id == null) return;
    _cek = true;
    try {
      final z = await widget.api.persetujuan(_id!);
      if (!mounted) return;
      if (z.status == 'disetujui') {
        _timer?.cancel();
        Navigator.of(context).pop(_id);
      } else if (z.status != 'menunggu') {
        _timer?.cancel();
        setState(() => _galat = 'Owner menolak bon ini${z.catatan == null || z.catatan!.isEmpty ? '' : ': ${z.catatan}'}.');
      }
    } on GalatApi {
      // koneksi sesaat putus: coba lagi di putaran berikut
    } finally {
      _cek = false;
    }
  }

  Future<void> _batal() async {
    _timer?.cancel();
    final id = _id;
    if (id != null && _galat == null) {
      try {
        await widget.api.batalkanPersetujuan(id);
      } on GalatApi {
        // tetap tutup; permintaan kedaluwarsa sendiri
      }
    }
    if (mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Izin bon lewat batas'),
        content: SizedBox(
          width: 420,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text('${widget.pelanggan.nama} · bon ${FormatTani.rupiah(widget.bon)}', style: const TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: 16),
            if (_galat != null)
              KotakGalat(_galat!)
            else ...[
              const CircularProgressIndicator(),
              const SizedBox(height: 16),
              Text(_id == null ? 'Mengirim permintaan…' : 'Menunggu persetujuan owner…'),
              const SizedBox(height: 4),
              const Text('Keranjang tetap aman. Owner menyetujui dari tab Persetujuan di HP.', style: TextStyle(color: WarnaTani.arang600), textAlign: TextAlign.center),
            ],
          ]),
        ),
        actions: [TextButton(onPressed: _batal, child: Text(_galat == null ? 'Batalkan permintaan' : 'Tutup'))],
      );
}
