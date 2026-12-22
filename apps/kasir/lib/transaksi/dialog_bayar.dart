import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum/kolom_rupiah.dart';
import '../umum/otorisasi.dart';
import 'dialog_izin_bon.dart';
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
/// Tab Bon (Alt+3) hanya untuk pelanggan terdaftar; lewat batas → minta izin Owner (HP) atau PIN Owner di sini.
class DialogBayar extends StatefulWidget {
  const DialogBayar({super.key, required this.total, required this.rekening, this.tombolCepat = tombolCepatBawaan, this.pelanggan, this.api, this.jedaCekIzin = const Duration(seconds: 5)});

  final int total;
  final List<Rekening> rekening;
  final List<int> tombolCepat;
  final Pelanggan? pelanggan;
  final ApiKasir? api;
  final Duration jedaCekIzin;

  static Future<RencanaBayar?> tampil(BuildContext context,
          {required int total, required List<Rekening> rekening, List<int> tombolCepat = tombolCepatBawaan, Pelanggan? pelanggan, ApiKasir? api, Duration jedaCekIzin = const Duration(seconds: 5)}) =>
      showDialog<RencanaBayar>(
          context: context, builder: (_) => DialogBayar(total: total, rekening: rekening, tombolCepat: tombolCepat, pelanggan: pelanggan, api: api, jedaCekIzin: jedaCekIzin));

  @override
  State<DialogBayar> createState() => _DialogBayarState();
}

class _DialogBayarState extends State<DialogBayar> {
  late final RencanaBayar r = RencanaBayar(total: widget.total);
  final _kunciTunai = GlobalKey<KolomRupiahState>();
  var _tab = 0; // 0 tunai, 1 transfer, 2 bon
  late int _sisaBon = widget.pelanggan?.sisaBon ?? 0;
  late int _batasBon = widget.pelanggan?.batasBon ?? 0;
  var _sisaDicek = false;

  bool get _bisaBon => widget.pelanggan != null;
  bool get _lewatBatas => r.bon && _sisaBon + r.jumlahBon > _batasBon;

  void _pilihTab(int t) {
    if (t == 2 && !_bisaBon) return;
    setState(() {
      _tab = t;
      r.tunai = 0;
      r.bon = t == 2;
      r.dp = 0;
      r.dpTransfer = false;
      r.transfer = t == 1 ? widget.total : 0;
      r.rekeningId = t == 1 && widget.rekening.isNotEmpty ? widget.rekening.first.id : null;
      r.dikonfirmasi = false;
    });
    if (t == 2 && !_sisaDicek) _cekSisaBon();
  }

  /// Sisa bon terbaru dari server (bon di cabang lain ikut dihitung). Offline: pakai data saat pelanggan dipilih.
  Future<void> _cekSisaBon() async {
    final api = widget.api;
    if (api == null) return;
    try {
      final d = await api.bonPelanggan(widget.pelanggan!.id);
      if (!mounted) return;
      setState(() {
        _sisaBon = d.sisaBon;
        _batasBon = d.batasBon;
        _sisaDicek = true;
      });
    } on GalatApi {
      // tetap boleh: server yang memutuskan; kalau ditolak, penjualan masuk tahanan.
    }
  }

  void _selesai() {
    if (!r.bisaSelesai) return;
    if (_lewatBatas && r.persetujuanId == null && r.token == null) return;
    Navigator.of(context).pop(r);
  }

  Future<void> _mintaIzin() async {
    final api = widget.api;
    if (api == null || !r.bisaSelesai) return;
    final id = await DialogIzinBon.tampil(context, api: api, pelanggan: widget.pelanggan!, bon: r.jumlahBon, jeda: widget.jedaCekIzin);
    if (id == null || !mounted) return;
    r.persetujuanId = id;
    Navigator.of(context).pop(r);
  }

  Future<void> _pinOwner() async {
    final api = widget.api;
    if (api == null || !r.bisaSelesai) return;
    final o = await mintaTokenPin(context, api,
        judul: 'PIN Owner', aksi: 'izin_bon', subjek: widget.pelanggan!.id.toString(), keterangan: 'Izinkan bon ${FormatTani.rupiah(r.jumlahBon)} untuk ${widget.pelanggan!.nama}');
    if (o == null || !mounted) return;
    r.token = o.token;
    Navigator.of(context).pop(r);
  }

  @override
  Widget build(BuildContext context) {
    final tema = Theme.of(context);
    return CallbackShortcuts(
      bindings: {
        const SingleActivator(LogicalKeyboardKey.digit1, alt: true): () => _pilihTab(0),
        const SingleActivator(LogicalKeyboardKey.digit2, alt: true): () => _pilihTab(1),
        const SingleActivator(LogicalKeyboardKey.digit3, alt: true): () => _pilihTab(2),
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
              Tooltip(
                message: _bisaBon ? '' : 'Pilih pelanggan dulu (F4). Pelanggan Umum tidak bisa bon.',
                child: ChoiceChip(label: const Text('Bon  Alt+3'), selected: _tab == 2, onSelected: _bisaBon ? (_) => _pilihTab(2) : null),
              ),
            ]),
            const SizedBox(height: 16),
            if (_tab == 2) ..._bon() else ...[
              if (_tab == 1) ..._transfer(),
              if (r.adaTunai) ..._tunai(),
              const Divider(height: 32),
              Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                Text(r.kurang > 0 && r.tunai > 0 ? 'KURANG' : 'KEMBALIAN', style: const TextStyle(fontWeight: FontWeight.w700)),
                AngkaBesar(FormatTani.rupiah(r.kurang > 0 && r.tunai > 0 ? r.kurang : r.kembalian), ukuran: 40, warna: r.kurang > 0 && r.tunai > 0 ? tema.colorScheme.error : WarnaTani.daun700),
              ]),
            ],
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal  Esc')),
          if (_lewatBatas) ...[
            TextButton(onPressed: r.bisaSelesai && widget.api != null ? _pinOwner : null, child: const Text('PIN Owner di sini')),
            FilledButton(
              style: FilledButton.styleFrom(backgroundColor: WarnaTani.gabah500, foregroundColor: WarnaTani.arang900),
              onPressed: r.bisaSelesai && widget.api != null ? _mintaIzin : null,
              child: const Text('Minta izin owner'),
            ),
          ] else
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

  List<Widget> _bon() {
    Widget baris(String l, int v, {bool tebal = false, Color? warna}) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 3),
          child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            Text(l, style: TextStyle(color: WarnaTani.arang600, fontWeight: tebal ? FontWeight.w700 : null)),
            Text(FormatTani.rupiah(v), style: TextStyle(fontWeight: tebal ? FontWeight.w700 : FontWeight.w600, color: warna, fontFeatures: TemaTani.angka)),
          ]),
        );
    final setelah = _sisaBon + r.jumlahBon;
    return [
      baris('Sisa bon sekarang', _sisaBon),
      baris('Batas bon', _batasBon),
      const SizedBox(height: 8),
      Wrap(spacing: 8, children: [
        ChoiceChip(label: const Text('DP tunai'), selected: !r.dpTransfer, onSelected: (_) => setState(() => r.dpTransfer = false)),
        ChoiceChip(
          label: const Text('DP transfer'),
          selected: r.dpTransfer,
          onSelected: widget.rekening.isEmpty
              ? null
              : (_) => setState(() {
                    r.dpTransfer = true;
                    r.rekeningId ??= widget.rekening.first.id;
                  }),
        ),
      ]),
      const SizedBox(height: 8),
      KolomRupiah(label: 'DP (opsional)', autofocus: true, saatUbah: (n) => setState(() => r.dp = n), saatKirim: _selesai),
      if (r.dpTransfer && r.dp > 0) ...[
        const SizedBox(height: 8),
        DropdownButtonFormField<int>(
          isExpanded: true,
          initialValue: r.rekeningId,
          decoration: const InputDecoration(labelText: 'Rekening tujuan'),
          items: [for (final x in widget.rekening) DropdownMenuItem(value: x.id, child: Text('${x.bank} ${x.nomor} · ${x.atasNama}'))],
          onChanged: (v) => setState(() => r.rekeningId = v),
        ),
        CheckboxListTile(
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
          value: r.dikonfirmasi,
          onChanged: (v) => setState(() => r.dikonfirmasi = v ?? false),
          title: const Text('Dana sudah masuk'),
        ),
      ],
      if (r.dp >= widget.total) const KotakGalat('DP harus lebih kecil dari total. Kalau lunas, pakai tab Tunai atau Transfer.'),
      const Divider(height: 24),
      baris('Jadi bon', r.jumlahBon, tebal: true),
      baris('Sisa bon setelah transaksi', setelah, tebal: true, warna: _lewatBatas ? WarnaTani.bata600 : null),
      if (_lewatBatas)
        Container(
          margin: const EdgeInsets.only(top: 8),
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(color: WarnaTani.gabah100, borderRadius: BorderRadius.circular(8), border: Border.all(color: WarnaTani.gabah500)),
          child: Row(children: [
            const Icon(LucideIcons.triangleAlert, size: 18, color: WarnaTani.arang900),
            const SizedBox(width: 8),
            Expanded(child: Text('Lebih ${FormatTani.rupiah(setelah - _batasBon)} dari batas ${FormatTani.rupiah(_batasBon)}. Perlu izin Owner.')),
          ]),
        ),
    ];
  }
}
