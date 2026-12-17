import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../kas/layar_kas.dart';
import '../transaksi/dialog_pelanggan.dart';
import '../transaksi/state.dart';
import '../umum/kolom_rupiah.dart';
import '../umum/otorisasi.dart';

final pelunasanHariIniProvider = FutureProvider<List<Pelunasan>>((ref) => ref.watch(apiKasirProvider).daftarPelunasan());

/// Ringkasan alokasi pelunasan sebelum disimpan, sama dengan server: bon tertua dulu.
({int lunas, int sebagian}) rencanaAlokasi(List<BonPelanggan> bon, int bayar) {
  final urut = [...bon]..sort((a, b) => a.tanggal.compareTo(b.tanggal));
  var sisa = bayar;
  var lunas = 0;
  var sebagian = 0;
  for (final b in urut) {
    if (sisa <= 0) break;
    if (sisa >= b.sisa) {
      lunas++;
    } else {
      sebagian++;
    }
    sisa -= b.sisa;
  }
  return (lunas: lunas, sebagian: sebagian);
}

/// Menu Bon & Pelunasan (desain §3.4). Hanya saat online: uang masuk harus tercatat di server lebih dulu.
class LayarBon extends StatelessWidget {
  const LayarBon({super.key});

  @override
  Widget build(BuildContext context) => const DefaultTabController(
    length: 2,
    child: Column(
      children: [
        TabBar(
          tabs: [
            Tab(text: 'Bayar bon'),
            Tab(text: 'Pelunasan hari ini'),
          ],
        ),
        Expanded(child: TabBarView(children: [_TabBayar(), _TabPelunasanHariIni()])),
      ],
    ),
  );
}

class _TabBayar extends ConsumerStatefulWidget {
  const _TabBayar();

  @override
  ConsumerState<_TabBayar> createState() => _TabBayarState();
}

class _TabBayarState extends ConsumerState<_TabBayar> {
  DaftarBon? _daftar;
  var _memuat = false;
  var _jumlah = 0;
  var _uang = 0;
  var _transfer = false;
  int? _rekeningId;
  var _dikonfirmasi = false;
  var _rekening = <Rekening>[];
  var _menyimpan = false;
  String _kunci = KlienApi.kunciBaru(); // sama di semua percobaan simpan formulir ini
  var _versiForm = 0;

  Future<void> _cari() async {
    final api = ref.read(apiKasirProvider);
    final h = await DialogCariPelanggan.tampil(context, api);
    if (h?.pelanggan == null || !mounted) return;
    await _muat(h!.pelanggan!.id);
  }

  Future<void> _muat(int id) async {
    setState(() => _memuat = true);
    final api = ref.read(apiKasirProvider);
    try {
      final d = await api.bonPelanggan(id);
      final r = (await api.daftarRekening()).where((x) => x.aktif).toList();
      if (!mounted) return;
      setState(() {
        _daftar = d;
        _rekening = r;
        _rekeningId = r.isEmpty ? null : r.first.id;
        _reset();
      });
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    } finally {
      if (mounted) setState(() => _memuat = false);
    }
  }

  void _reset() {
    _jumlah = 0;
    _uang = 0;
    _transfer = false;
    _dikonfirmasi = false;
    _kunci = KlienApi.kunciBaru();
    _versiForm++;
  }

  bool get _valid {
    final d = _daftar;
    if (d == null || _jumlah <= 0 || _jumlah > d.sisaBon) return false;
    if (_transfer) return _rekeningId != null && _dikonfirmasi;
    return _uang >= _jumlah;
  }

  Future<void> _simpan() async {
    if (!_valid || _menyimpan) return;
    setState(() => _menyimpan = true);
    final d = _daftar!;
    try {
      final p = await ref.read(apiKasirProvider).bayarBon({
        'pelanggan_id': d.pelangganId,
        'jumlah': _jumlah,
        'metode': _transfer ? 'transfer' : 'tunai',
        if (!_transfer) 'uang_diterima': _uang,
        if (_transfer) ...{'rekening_id': _rekeningId, 'dikonfirmasi': true},
      }, kunci: _kunci);
      ref.read(layananStrukProvider).cetakPelunasan(p, bukaLaci: !_transfer).catchError((Object e) {
        if (mounted) tampilkanToast(context, 'Pelunasan tersimpan, tetapi struk gagal dicetak: $e', galat: true);
      });
      ref.invalidate(pelunasanHariIniProvider);
      ref.invalidate(ringkasanKasProvider);
      if (!mounted) return;
      tampilkanToast(context, 'Pelunasan ${p.nomor} tersimpan${p.kembalian > 0 ? ' · Kembalian ${FormatTani.rupiah(p.kembalian)}' : ''}');
      await _muat(d.pelangganId);
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    } finally {
      if (mounted) setState(() => _menyimpan = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final online = ref.watch(koneksiProvider).value ?? true;
    final d = _daftar;
    return CallbackShortcuts(
      bindings: {const SingleActivator(LogicalKeyboardKey.f4): _cari},
      child: Focus(
        autofocus: true,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      children: [
                        Expanded(child: Text(d?.nama ?? 'Pilih pelanggan', style: Theme.of(context).textTheme.headlineSmall)),
                        OutlinedButton.icon(onPressed: _cari, icon: const Icon(LucideIcons.search, size: 18), label: const Text('Cari pelanggan  F4')),
                      ],
                    ),
                    if (d != null)
                      Text(
                        'Sisa bon ${FormatTani.rupiah(d.sisaBon)} · Batas ${FormatTani.rupiah(d.batasBon)} · Poin ${FormatTani.ribuan(d.saldoPoin)}',
                        style: const TextStyle(color: WarnaTani.arang600),
                      ),
                    const SizedBox(height: 12),
                    Expanded(child: _tabel(d)),
                  ],
                ),
              ),
              const SizedBox(width: 16),
              if (d != null) SizedBox(width: 360, child: _form(d, online)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _tabel(DaftarBon? d) {
    if (_memuat) return const Center(child: CircularProgressIndicator());
    if (d == null) return const StatusKosong(pesan: 'Tekan F4 untuk mencari pelanggan.');
    if (d.bon.isEmpty) return const StatusKosong(pesan: 'Pelanggan ini tidak punya bon.');
    return SingleChildScrollView(
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: DataTable(
          columnSpacing: 20,
          columns: const [
            DataColumn(label: Text('Tanggal')),
            DataColumn(label: Text('No. transaksi')),
            DataColumn(label: Text('Cabang')),
            DataColumn(label: Text('Jumlah'), numeric: true),
            DataColumn(label: Text('Terbayar'), numeric: true),
            DataColumn(label: Text('Sisa'), numeric: true),
          ],
          rows: [
            for (final b in d.bon)
              DataRow(
                cells: [
                  DataCell(Text('${tanggalPendek(b.tanggal)} · ${b.umurHari} hr')),
                  DataCell(Text(b.nomorTransaksi)),
                  DataCell(Text(b.namaLokasi)),
                  DataCell(Text(FormatTani.ribuan(b.jumlah))),
                  DataCell(Text(FormatTani.ribuan(b.terbayar + b.berkurangRetur))),
                  DataCell(Text(FormatTani.ribuan(b.sisa), style: const TextStyle(fontWeight: FontWeight.w700))),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Widget _form(DaftarBon d, bool online) {
    final a = rencanaAlokasi(d.bon, _jumlah);
    final kembali = !_transfer && _uang > _jumlah ? _uang - _jumlah : 0;
    return Column(
      key: ValueKey(_versiForm),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        KolomRupiah(label: 'Bayar sejumlah', awal: _jumlah, saatUbah: (n) => setState(() => _jumlah = n)),
        Align(
          alignment: Alignment.centerLeft,
          child: TextButton(
            onPressed: d.sisaBon <= 0
                ? null
                : () => setState(() {
                    _jumlah = d.sisaBon;
                    _uang = d.sisaBon; // kolom uang diterima ikut terisi (uang pas)
                    _versiForm++;
                  }),
            child: const Text('Lunasi semua'),
          ),
        ),
        if (_jumlah > d.sisaBon) const KotakGalat('Melebihi sisa bon pelanggan.'),
        if (_jumlah > 0 && _jumlah <= d.sisaBon) Text('Lunas: ${a.lunas} bon, sebagian: ${a.sebagian} bon', style: const TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(height: 12),
        Wrap(
          spacing: 8,
          children: [
            ChoiceChip(label: const Text('Tunai'), selected: !_transfer, onSelected: (_) => setState(() => _transfer = false)),
            ChoiceChip(label: const Text('Transfer'), selected: _transfer, onSelected: _rekening.isEmpty ? null : (_) => setState(() => _transfer = true)),
          ],
        ),
        const SizedBox(height: 8),
        if (!_transfer) ...[
          KolomRupiah(label: 'Uang diterima', awal: _uang, saatUbah: (n) => setState(() => _uang = n)),
          if (kembali > 0)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text('Kembalian ${FormatTani.rupiah(kembali)}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            ),
        ] else ...[
          DropdownButtonFormField<int>(
            isExpanded: true,
            initialValue: _rekeningId,
            decoration: const InputDecoration(labelText: 'Rekening tujuan'),
            items: [for (final x in _rekening) DropdownMenuItem(value: x.id, child: Text('${x.bank} ${x.nomor} · ${x.atasNama}'))],
            onChanged: (v) => setState(() => _rekeningId = v),
          ),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            controlAffinity: ListTileControlAffinity.leading,
            value: _dikonfirmasi,
            onChanged: (v) => setState(() => _dikonfirmasi = v ?? false),
            title: const Text('Dana sudah masuk'),
          ),
        ],
        const Spacer(),
        if (!online) const KotakGalat('Pelunasan hanya bisa disimpan saat online.'),
        const SizedBox(height: 8),
        SizedBox(
          height: 52,
          child: FilledButton(onPressed: online && _valid && !_menyimpan ? _simpan : null, child: const Text('Simpan & cetak struk')),
        ),
      ],
    );
  }
}

class _TabPelunasanHariIni extends ConsumerWidget {
  const _TabPelunasanHariIni();

  Future<void> _cetakUlang(BuildContext context, WidgetRef ref, Pelunasan p) async {
    try {
      final baru = await ref.read(apiKasirProvider).cetakUlangPelunasan(p.id);
      await ref.read(layananStrukProvider).cetakPelunasan(baru, ulang: true);
      if (context.mounted) tampilkanToast(context, 'Struk ${baru.nomor} dicetak ulang.');
    } on Object catch (e) {
      if (context.mounted) tampilkanToast(context, e is GalatApi ? e.pesan : e.toString().replaceFirst('Exception: ', ''), galat: true);
    }
  }

  /// B5: alasan → PIN Owner/Admin → batalkan (hari yang sama, kas masih buka).
  Future<void> _batalkan(BuildContext context, WidgetRef ref, Pelunasan p) async {
    final alasan = await mintaAlasan(context);
    if (alasan == null || !context.mounted) return;
    final api = ref.read(apiKasirProvider);
    final o = await mintaTokenPin(context, api, aksi: 'batalkan_pelunasan', keterangan: 'Batalkan ${p.nomor}', subjek: p.id.toString());
    if (o == null) return;
    try {
      await api.batalkanPelunasan(p.id, token: o.token, alasan: alasan);
      ref.invalidate(pelunasanHariIniProvider);
      ref.invalidate(ringkasanKasProvider);
      if (context.mounted) tampilkanToast(context, '${p.nomor} dibatalkan. Disetujui ${o.namaPemberi}.');
    } on GalatApi catch (e) {
      if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final daftar = ref.watch(pelunasanHariIniProvider);
    return daftar.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat pelunasan.', aksi: () => ref.invalidate(pelunasanHariIniProvider)),
      data: (l) => l.isEmpty
          ? const StatusKosong(pesan: 'Belum ada pelunasan hari ini.')
          : ListView(
              children: [
                for (final p in l)
                  ListTile(
                    title: Text('${p.nomor} · ${FormatTani.rupiah(p.jumlah)}'),
                    subtitle: Text('${jamMenit(p.dibuatPada)} · ${p.namaPelanggan} · ${p.metode == 'tunai' ? 'Tunai' : 'Transfer'} · ${p.namaKasir}'),
                    trailing: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        if (p.status == 'batal') const BadgeStatus('Batal', jenis: JenisStatus.bahaya),
                        if (p.status != 'batal') OutlinedButton(onPressed: () => _cetakUlang(context, ref, p), child: const Text('Cetak ulang')),
                        const SizedBox(width: 8),
                        if (p.status != 'batal') OutlinedButton(onPressed: () => _batalkan(context, ref, p), child: const Text('Batalkan')),
                      ],
                    ),
                  ),
              ],
            ),
    );
  }
}
