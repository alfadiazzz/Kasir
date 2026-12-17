import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../transaksi/state.dart';
import '../umum/kolom_rupiah.dart';
import 'pecahan.dart';

final ringkasanKasProvider = FutureProvider<SesiKas?>((ref) async {
  final kas = await ref.watch(kasProvider.future);
  final sesi = kas.aktif;
  return sesi == null ? null : ref.watch(apiKasirProvider).ringkasanKas(sesi.id);
});

final transaksiHariIniProvider = FutureProvider<List<Transaksi>>((ref) => ref.watch(apiKasirProvider).daftarTransaksi());

/// Menu Kas: buka kas, pengeluaran, tutup kas, dan daftar transaksi hari ini (cetak ulang & batalkan).
class LayarKas extends ConsumerWidget {
  const LayarKas({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => DefaultTabController(
        length: 2,
        child: Column(children: [
          const TabBar(tabs: [Tab(text: 'Kas'), Tab(text: 'Transaksi hari ini')]),
          const Expanded(child: TabBarView(children: [_TabKas(), _TabTransaksi()])),
        ]),
      );
}

String _tanggalID(String iso) {
  final d = DateTime.parse(iso);
  return '${d.day.toString().padLeft(2, '0')}-${d.month.toString().padLeft(2, '0')}-${d.year}';
}

class _TabKas extends ConsumerStatefulWidget {
  const _TabKas();

  @override
  ConsumerState<_TabKas> createState() => _TabKasState();
}

class _TabKasState extends ConsumerState<_TabKas> {
  var _modal = 0;
  String? _galat;
  var _sibuk = false;

  void _segarkan() {
    ref.invalidate(kasProvider);
    ref.invalidate(ringkasanKasProvider);
    ref.invalidate(transaksiHariIniProvider);
  }

  Future<void> _buka() async {
    setState(() { _sibuk = true; _galat = null; });
    try {
      await ref.read(apiKasirProvider).bukaKas(_modal);
      _segarkan();
    } on GalatApi catch (e) {
      if (mounted) setState(() => _galat = e.pesan);
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _pengeluaran(SesiKas sesi) async {
    final r = await showDialog<(int, String)>(context: context, builder: (_) => const _DialogPengeluaran());
    if (r == null) return;
    try {
      await ref.read(apiKasirProvider).catatPengeluaran(sesi.id, jumlah: r.$1, keterangan: r.$2);
      _segarkan();
      if (mounted) tampilkanToast(context, 'Pengeluaran ${FormatTani.rupiah(r.$1)} dicatat.');
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  Future<void> _tutup(SesiKas sesi) async {
    final p = ref.read(pengaturanServerProvider).value ?? const {};
    final hasil = await showDialog<SesiKas>(
      context: context,
      builder: (_) => _DialogTutupKas(sesi: sesi, api: ref.read(apiKasirProvider), pecahan: pecahanDariSetelan(p['kas_pecahan']), ambang: int.tryParse(p['selisih_kas_ambang'] ?? '') ?? 10000),
    );
    if (hasil == null) return;
    _segarkan();
    if (mounted) tampilkanToast(context, 'Kas ditutup. Selisih ${FormatTani.rupiah(hasil.selisih ?? 0)}.', galat: hasil.selisihBesar);
  }

  @override
  Widget build(BuildContext context) {
    final kas = ref.watch(kasProvider);
    final ringkasan = ref.watch(ringkasanKasProvider);
    return kas.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat kas.', aksi: _segarkan),
      data: (k) {
        if (k.belumDitutup != null) {
          final l = k.belumDitutup!;
          return Center(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              KotakGalat('Kas tanggal ${_tanggalID(l.tanggal)} belum ditutup. Tutup dulu sebelum membuka kas hari ini.'),
              const SizedBox(height: 16),
              FilledButton(onPressed: () => _tutup(l), child: const Text('Tutup kas tersebut')),
            ]),
          );
        }
        final sesi = k.aktif;
        if (sesi == null) {
          return Center(
            child: SizedBox(
              width: 380,
              child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text('Buka kas', style: Theme.of(context).textTheme.headlineSmall),
                const SizedBox(height: 16),
                if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
                KolomRupiah(label: 'Modal awal (uang di laci)', autofocus: true, saatUbah: (n) => _modal = n, saatKirim: _buka),
                const SizedBox(height: 16),
                FilledButton(onPressed: _sibuk ? null : _buka, child: const Text('Buka kas  Enter')),
              ]),
            ),
          );
        }
        final r = ringkasan.value;
        Widget baris(String l, int? v, {bool tebal = false}) => Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                Expanded(child: Text(l, style: TextStyle(fontWeight: tebal ? FontWeight.w700 : null))),
                Text(v == null ? '-' : FormatTani.rupiah(v), style: TextStyle(fontSize: tebal ? 22 : 16, fontWeight: tebal ? FontWeight.w700 : FontWeight.w600)),
              ]),
            );
        return Center(
          child: SizedBox(
            width: 460,
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text('Kas ${_tanggalID(sesi.tanggal)} · buka', style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 16),
              baris('Modal awal', r?.modalAwal ?? sesi.modalAwal),
              baris('Penjualan tunai', r?.tunai),
              baris('Penjualan transfer', r?.transfer),
              baris('Pengeluaran kas', r?.pengeluaran),
              const Divider(),
              baris('Uang seharusnya di laci', r?.uangSeharusnya, tebal: true),
              Text('${r?.jumlahTransaksi ?? 0} transaksi hari ini', style: const TextStyle(color: WarnaTani.arang600)),
              const SizedBox(height: 24),
              Row(children: [
                Expanded(child: OutlinedButton(onPressed: () => _pengeluaran(sesi), child: const Text('Catat pengeluaran'))),
                const SizedBox(width: 12),
                Expanded(child: FilledButton(onPressed: () => _tutup(sesi), child: const Text('Tutup kas'))),
              ]),
            ]),
          ),
        );
      },
    );
  }
}

class _DialogPengeluaran extends StatefulWidget {
  const _DialogPengeluaran();

  @override
  State<_DialogPengeluaran> createState() => _DialogPengeluaranState();
}

class _DialogPengeluaranState extends State<_DialogPengeluaran> {
  var _jumlah = 0;
  final _ket = TextEditingController();

  @override
  void dispose() {
    _ket.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Pengeluaran kas'),
        content: SizedBox(
          width: 380,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            KolomRupiah(label: 'Jumlah', autofocus: true, saatUbah: (n) => setState(() => _jumlah = n)),
            const SizedBox(height: 12),
            TextField(controller: _ket, decoration: const InputDecoration(labelText: 'Keterangan (mis. beli plastik, bayar kuli)'), onChanged: (_) => setState(() {})),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _jumlah > 0 && _ket.text.trim().isNotEmpty ? () => Navigator.of(context).pop((_jumlah, _ket.text.trim())) : null, child: const Text('Simpan')),
        ],
      );
}

class _DialogTutupKas extends StatefulWidget {
  const _DialogTutupKas({required this.sesi, required this.api, required this.pecahan, required this.ambang});

  final SesiKas sesi;
  final ApiKasir api;
  final List<int> pecahan;
  final int ambang;

  @override
  State<_DialogTutupKas> createState() => _DialogTutupKasState();
}

class _DialogTutupKasState extends State<_DialogTutupKas> {
  final Map<int, int> _lembar = {};
  var _koin = 0;
  var _totalLangsung = false;
  var _totalDihitung = 0;
  int? _seharusnya;
  String? _galat;
  var _sibuk = false;
  final _catatan = TextEditingController();

  @override
  void initState() {
    super.initState();
    widget.api.ringkasanKas(widget.sesi.id).then((r) {
      if (mounted) setState(() => _seharusnya = r.uangSeharusnya);
    }).catchError((Object _) {});
  }

  @override
  void dispose() {
    _catatan.dispose();
    super.dispose();
  }

  int get _dihitung => _totalLangsung ? _totalDihitung : hitungUang(_lembar, _koin);

  Future<void> _simpan() async {
    setState(() { _sibuk = true; _galat = null; });
    try {
      final s = await widget.api.tutupKas(
        widget.sesi.id,
        rincian: _totalLangsung ? null : rincianServer(_lembar, _koin),
        uangDihitung: _totalLangsung ? _totalDihitung : null,
        catatan: _catatan.text.trim().isEmpty ? null : _catatan.text.trim(),
      );
      if (mounted) Navigator.of(context).pop(s);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) {
    final selisih = _seharusnya == null ? null : _dihitung - _seharusnya!;
    final besar = selisih != null && selisih.abs() > widget.ambang;
    return AlertDialog(
      title: const Text('Tutup kas'),
      content: SizedBox(
        width: 460,
        child: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
            SwitchListTile(contentPadding: EdgeInsets.zero, value: _totalLangsung, title: const Text('Isi total saja (tanpa rincian pecahan)'), onChanged: (v) => setState(() => _totalLangsung = v)),
            if (_totalLangsung)
              KolomRupiah(label: 'Total uang di laci', autofocus: true, saatUbah: (n) => setState(() => _totalDihitung = n))
            else ...[
              for (final p in widget.pecahan)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Row(children: [
                    SizedBox(width: 110, child: Text(FormatTani.rupiah(p))),
                    const Text('×  '),
                    SizedBox(
                      width: 90,
                      child: TextField(
                        key: ValueKey('lembar-$p'),
                        keyboardType: TextInputType.number,
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        decoration: const InputDecoration(isDense: true, hintText: '0'),
                        onChanged: (t) => setState(() => _lembar[p] = int.tryParse(t) ?? 0),
                      ),
                    ),
                    const Spacer(),
                    Text(FormatTani.rupiah(p * (_lembar[p] ?? 0))),
                  ]),
                ),
              KolomRupiah(label: 'Total koin', saatUbah: (n) => setState(() => _koin = n)),
            ],
            const Divider(height: 24),
            _baris('Seharusnya', _seharusnya),
            _baris('Dihitung', _dihitung),
            if (selisih != null)
              Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                const Text('Selisih', style: TextStyle(fontWeight: FontWeight.w700)),
                Text(FormatTani.rupiah(selisih), key: const ValueKey('selisih'), style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: besar ? WarnaTani.bata600 : WarnaTani.daun700)),
              ]),
            if (besar) const Padding(padding: EdgeInsets.only(top: 8), child: BadgeStatus('Selisih besar. Hitung ulang sebelum menutup.', jenis: JenisStatus.bahaya)),
            const SizedBox(height: 8),
            TextField(controller: _catatan, decoration: const InputDecoration(labelText: 'Catatan (opsional)')),
          ]),
        ),
      ),
      actions: [
        TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Batal')),
        FilledButton(onPressed: _sibuk || _dihitung == 0 ? null : _simpan, child: const Text('Tutup kas')),
      ],
    );
  }

  Widget _baris(String l, int? v) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 2),
        child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(l), Text(v == null ? '…' : FormatTani.rupiah(v), style: const TextStyle(fontWeight: FontWeight.w600))]),
      );
}

class _TabTransaksi extends ConsumerWidget {
  const _TabTransaksi();

  Future<void> _cetakUlang(BuildContext context, WidgetRef ref, Transaksi t) async {
    try {
      final baru = await ref.read(apiKasirProvider).cetakUlang(t.id);
      await ref.read(layananStrukProvider).cetak(baru, ulang: true);
      if (context.mounted) tampilkanToast(context, 'Struk ${baru.nomor} dicetak ulang.');
    } on Object catch (e) {
      if (context.mounted) tampilkanToast(context, e is GalatApi ? e.pesan : e.toString().replaceFirst('Exception: ', ''), galat: true);
    }
  }

  /// Void (B2): alasan → PIN Owner/Admin → token sekali pakai → batalkan. PIN tidak pernah disimpan.
  Future<void> _batalkan(BuildContext context, WidgetRef ref, Transaksi t) async {
    final alasan = await showDialog<String>(context: context, builder: (_) => const _DialogAlasan());
    if (alasan == null || !context.mounted) return;
    final api = ref.read(apiKasirProvider);
    String? galat;
    while (true) {
      if (!context.mounted) return;
      final pin = await DialogPin.tampil(context, judul: 'PIN Owner/Admin', keterangan: 'Batalkan ${t.nomor}', galat: galat);
      if (pin == null || !context.mounted) return;
      try {
        final o = await api.mintaOtorisasi(pin: pin, aksi: 'batalkan_transaksi', subjek: t.id.toString());
        await api.batalkanTransaksi(t.id, token: o.token, alasan: alasan);
        ref.invalidate(transaksiHariIniProvider);
        ref.invalidate(kasProvider);
        ref.invalidate(ringkasanKasProvider);
        if (context.mounted) tampilkanToast(context, '${t.nomor} dibatalkan. Disetujui ${o.namaPemberi}.');
        return;
      } on GalatApi catch (e) {
        if (e.status == 422 && e.pesan.contains('salah')) {
          galat = e.pesan; // PIN salah: minta lagi (server mengunci perangkat setelah 5 kali)
          continue;
        }
        if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
        return;
      }
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final daftar = ref.watch(transaksiHariIniProvider);
    return daftar.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat transaksi.', aksi: () => ref.invalidate(transaksiHariIniProvider)),
      data: (l) => l.isEmpty
          ? const StatusKosong(pesan: 'Belum ada transaksi hari ini.')
          : ListView(children: [
              for (final t in l)
                ListTile(
                  title: Text('${t.nomor} · ${FormatTani.rupiah(t.total)}'),
                  subtitle: Text('${t.dibuatPada.toLocal().hour.toString().padLeft(2, '0')}:${t.dibuatPada.toLocal().minute.toString().padLeft(2, '0')} · ${t.namaKasir} · ${t.pelanggan?.nama ?? 'Umum'}${t.dibatalkan ? ' · DIBATALKAN' : ''}'),
                  trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                    if (t.dibatalkan) const BadgeStatus('Batal', jenis: JenisStatus.bahaya),
                    if (!t.dibatalkan) OutlinedButton(onPressed: () => _cetakUlang(context, ref, t), child: const Text('Cetak ulang')),
                    const SizedBox(width: 8),
                    if (!t.dibatalkan) OutlinedButton(onPressed: () => _batalkan(context, ref, t), child: const Text('Batalkan')),
                  ]),
                ),
            ]),
    );
  }
}

class _DialogAlasan extends StatefulWidget {
  const _DialogAlasan();

  @override
  State<_DialogAlasan> createState() => _DialogAlasanState();
}

class _DialogAlasanState extends State<_DialogAlasan> {
  final _c = TextEditingController();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Alasan pembatalan'),
        content: TextField(controller: _c, autofocus: true, decoration: const InputDecoration(labelText: 'Alasan'), onChanged: (_) => setState(() {})),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _c.text.trim().isEmpty ? null : () => Navigator.of(context).pop(_c.text.trim()), child: const Text('Lanjut ke PIN')),
        ],
      );
}
