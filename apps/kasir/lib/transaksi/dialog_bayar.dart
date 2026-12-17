import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum/kolom_rupiah.dart';
import 'pembayaran.dart';

const tombolCepatBawaan = [100000, 150000, 200000, 250000];

/// Dua pembulatan ke atas dari [sisa] (ke 10rb/50rb/100rb terdekat, di atas sisa), lalu
/// nominal pengaturan yang belum muncul dan >= sisa. Contoh 137.500 → 140rb, 150rb, …
List<int> nominalCepat(int sisa, List<int> pengaturan) {
  final hasil = <int>[];
  for (final kelipatan in const [10000, 50000, 100000]) {
    final n = (sisa + kelipatan - 1) ~/ kelipatan * kelipatan;
    if (n > sisa && !hasil.contains(n) && hasil.length < 2) hasil.add(n);
  }
  for (final n in pengaturan) {
    if (n >= sisa && !hasil.contains(n)) hasil.add(n);
  }
  return hasil;
}

/// Dialog Bayar (desain §3.3). Mengembalikan [RencanaBayar] yang valid, atau null kalau dibatalkan.
/// Bon ditampilkan nonaktif: hadir di Tahap 4.
class DialogBayar extends StatefulWidget {
  const DialogBayar({super.key, required this.total, required this.rekening, this.tombolCepat = tombolCepatBawaan});

  final int total;
  final List<Rekening> rekening;
  final List<int> tombolCepat;

  static Future<RencanaBayar?> tampil(BuildContext context, {required int total, required List<Rekening> rekening, List<int> tombolCepat = tombolCepatBawaan}) =>
      showDialog<RencanaBayar>(context: context, builder: (_) => DialogBayar(total: total, rekening: rekening, tombolCepat: tombolCepat));

  @override
  State<DialogBayar> createState() => _DialogBayarState();
}

class _DialogBayarState extends State<DialogBayar> {
  late final RencanaBayar r = RencanaBayar(total: widget.total);
  final _kunciTunai = GlobalKey<KolomRupiahState>();
  var _tab = 0; // 0 tunai, 1 transfer

  void _pilihTab(int t) => setState(() {
        _tab = t;
        r.tunai = 0;
        r.transfer = t == 1 ? widget.total : 0;
        r.rekeningId = t == 1 && widget.rekening.isNotEmpty ? widget.rekening.first.id : null;
        r.dikonfirmasi = false;
      });

  void _selesai() {
    if (r.bisaSelesai) Navigator.of(context).pop(r);
  }

  @override
  Widget build(BuildContext context) {
    final tema = Theme.of(context);
    return CallbackShortcuts(
      bindings: {
        const SingleActivator(LogicalKeyboardKey.digit1, alt: true): () => _pilihTab(0),
        const SingleActivator(LogicalKeyboardKey.digit2, alt: true): () => _pilihTab(1),
      },
      child: AlertDialog(
        title: const Text('Pembayaran'),
        content: SizedBox(
          width: 520,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
              decoration: BoxDecoration(
                color: WarnaTani.krem50,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: WarnaTani.arang300),
              ),
              child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                const Text('Total belanja', style: TextStyle(fontSize: 15, color: WarnaTani.arang600, fontWeight: FontWeight.w600)),
                Text(FormatTani.rupiah(widget.total), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka)),
              ]),
            ),
            const SizedBox(height: 16),
            Wrap(spacing: 8, runSpacing: 8, children: [
              ChoiceChip(label: const Text('Tunai  Alt+1'), selected: _tab == 0, onSelected: (_) => _pilihTab(0)),
              ChoiceChip(label: const Text('Transfer  Alt+2'), selected: _tab == 1, onSelected: (_) => _pilihTab(1)),
              const ChoiceChip(label: Text('Bon · Tahap 4'), selected: false, onSelected: null),
            ]),
            const SizedBox(height: 16),
            if (_tab == 1) ..._transfer(),
            if (r.adaTunai) ..._tunai(),
            const Divider(height: 32),
            Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
              Text(r.kurang > 0 && r.tunai > 0 ? 'KURANG' : 'KEMBALIAN', style: const TextStyle(fontWeight: FontWeight.w700)),
              AngkaBesar(FormatTani.rupiah(r.kurang > 0 && r.tunai > 0 ? r.kurang : r.kembalian), ukuran: 40, warna: r.kurang > 0 && r.tunai > 0 ? tema.colorScheme.error : WarnaTani.daun700),
            ]),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal  Esc')),
          FilledButton(onPressed: r.bisaSelesai ? _selesai : null, child: const Text('Selesai  Enter')),
        ],
      ),
    );
  }

  List<Widget> _tunai() => [
        KolomRupiah(key: _kunciTunai, label: 'Uang diterima', autofocus: true, saatUbah: (n) => setState(() => r.tunai = n), saatKirim: _selesai),
        const SizedBox(height: 8),
        Wrap(spacing: 8, runSpacing: 8, children: [
          OutlinedButton(
            style: OutlinedButton.styleFrom(
              backgroundColor: WarnaTani.daun100,
              foregroundColor: WarnaTani.daun800,
              side: const BorderSide(color: WarnaTani.daun700),
            ),
            onPressed: () => _kunciTunai.currentState?.aturNilai(r.sisaTunai),
            child: const Text('Uang pas'),
          ),
          for (final n in nominalCepat(r.sisaTunai, widget.tombolCepat))
            OutlinedButton(onPressed: () => _kunciTunai.currentState?.aturNilai(n), child: Text(n % 1000 == 0 ? '${n ~/ 1000}rb' : FormatTani.rupiah(n))),
        ]),
      ];

  List<Widget> _transfer() => [
        if (widget.rekening.isEmpty)
          const KotakGalat('Belum ada rekening tujuan. Minta Owner menambahkannya di Manajemen.')
        else ...[
          DropdownButtonFormField<int>(
              isExpanded: true,
            initialValue: r.rekeningId,
            decoration: const InputDecoration(labelText: 'Rekening tujuan'),
            items: [for (final x in widget.rekening) DropdownMenuItem(value: x.id, child: Text('${x.bank} ${x.nomor} · ${x.atasNama}'))],
            onChanged: (v) => setState(() => r.rekeningId = v),
          ),
          const SizedBox(height: 8),
          KolomRupiah(label: 'Jumlah transfer', awal: widget.total, saatUbah: (n) => setState(() {
                r.transfer = n.clamp(0, 1 << 40);
                if (!r.adaTunai) r.tunai = 0;
              })),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            controlAffinity: ListTileControlAffinity.leading,
            value: r.dikonfirmasi,
            onChanged: (v) => setState(() => r.dikonfirmasi = v ?? false),
            title: const Text('Dana sudah masuk'),
          ),
          if (r.transfer > widget.total) const KotakGalat('Transfer tidak boleh melebihi total belanja.'),
          const SizedBox(height: 4),
        ],
      ];
}
