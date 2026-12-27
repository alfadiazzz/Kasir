import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../transaksi/state.dart';

/// Permintaan cabang yang menunggu keputusan, untuk angka di menu. Diambil ulang berkala oleh kerangka.
final permintaanMenungguProvider = FutureProvider<int>((ref) => ref.watch(apiGudangProvider).jumlahPermintaanMenunggu());

String _waktu(String? iso) {
  if (iso == null) return '';
  final d = DateTime.parse(iso).toLocal();
  String dua(int n) => '$n'.padLeft(2, '0');
  return '${dua(d.day)}-${dua(d.month)} ${dua(d.hour)}.${dua(d.minute)}';
}

/// Menu Permintaan di Kasir Toko Pusat: permintaan cabang disetujui di sini dulu, baru muncul di PDA gudang.
class LayarPermintaan extends ConsumerStatefulWidget {
  const LayarPermintaan({super.key});

  @override
  ConsumerState<LayarPermintaan> createState() => _LayarPermintaanState();
}

class _LayarPermintaanState extends ConsumerState<LayarPermintaan> {
  List<PermintaanBarang>? _daftar;
  PermintaanBarang? _pilih;
  String? _galat;
  var _sibuk = false;

  ApiGudang get _api => ref.read(apiGudangProvider);

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final d = await _api.daftarPermintaan();
      if (!mounted) return;
      setState(() {
        _daftar = d;
        _galat = null;
      });
      if (_pilih == null) {
        final pertama = d.where((p) => p.status == 'menunggu').lastOrNull; // server mengurutkan terbaru dulu
        if (pertama != null) await _buka(pertama);
      }
    } on GalatApi catch (e) {
      if (mounted) setState(() => _galat = e.pesan);
    }
  }

  Future<void> _buka(PermintaanBarang p) async {
    if (p.status != 'menunggu') {
      setState(() => _pilih = p);
      return;
    }
    try {
      final detail = await _api.permintaan(p.id); // stok cabang dan sisa pusat terbaru
      if (mounted) setState(() => _pilih = detail);
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  Future<void> _putuskan(Future<void> Function() aksi, String sukses) async {
    if (_sibuk) return;
    setState(() => _sibuk = true);
    try {
      await aksi();
      if (mounted) tampilkanToast(context, sukses);
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
      if (e.terputus) {
        if (mounted) setState(() => _sibuk = false);
        return; // isian dipertahankan
      }
    }
    if (!mounted) return;
    setState(() {
      _sibuk = false;
      _pilih = null;
    });
    ref.invalidate(permintaanMenungguProvider);
    // Jatah cabang berubah: layar transaksi langsung memakai angka baru.
    ref.read(sinkronProvider).jalankan().catchError((Object _) {});
    await _muat();
  }

  Future<String?> _alasan(String judul, String tombol) => showDialog<String>(context: context, builder: (_) => _DialogAlasan(judul: judul, tombol: tombol));

  Future<void> _tolak(PermintaanBarang p) async {
    final a = await _alasan('Tolak permintaan ${p.lokasi.nama}?', 'Tolak');
    if (a != null) await _putuskan(() => _api.tolakPermintaan(p.id, alasan: a), 'Permintaan ${p.lokasi.nama} ditolak.');
  }

  Future<void> _tarik(PermintaanBarang p) async {
    final a = await _alasan('Tarik persetujuan ${p.lokasi.nama}?', 'Tarik');
    if (a != null) await _putuskan(() => _api.kembalikanPermintaan(p.id, catatan: a), 'Persetujuan ditarik. Barangnya bisa dijual lagi.');
  }

  @override
  Widget build(BuildContext context) {
    // Permintaan baru masuk saat layar terbuka: daftar kiri ikut, isian di kanan tidak terganggu.
    ref.listen(permintaanMenungguProvider, (lama, baru) {
      if (baru.hasValue && lama?.value != baru.value) _muat();
    });
    final daftar = _daftar;
    if (daftar == null) {
      return _galat == null ? const Center(child: CircularProgressIndicator()) : StatusKosong(pesan: _galat!, aksi: _muat);
    }
    final menunggu = daftar.where((p) => p.status == 'menunggu').toList().reversed.toList(); // paling lama menunggu di atas
    final riwayat = daftar.where((p) => p.status != 'menunggu').toList();
    return Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      SizedBox(
        width: 320,
        child: Material(
          color: WarnaTani.putih,
          child: ListView(children: [
            _judul('MENUNGGU (${menunggu.length})'),
            if (menunggu.isEmpty) const Padding(padding: EdgeInsets.fromLTRB(16, 0, 16, 12), child: Text('Tidak ada permintaan yang menunggu.')),
            for (final p in menunggu) _item(p),
            if (riwayat.isNotEmpty) _judul('RIWAYAT'),
            for (final p in riwayat) _item(p),
          ]),
        ),
      ),
      const VerticalDivider(width: 1),
      Expanded(child: _pilih == null ? const StatusKosong(pesan: 'Pilih permintaan cabang di sebelah kiri.') : _detail(_pilih!)),
    ]);
  }

  Widget _judul(String t) => Padding(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
        child: Text(t, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600)),
      );

  Widget _item(PermintaanBarang p) => ListTile(
        key: ValueKey('permintaan-${p.id}'),
        selected: p.id == _pilih?.id,
        selectedTileColor: WarnaTani.daun100,
        title: Text(p.lokasi.nama, style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text('${p.baris.length} barang · ${_waktu(p.dibuatPada)}'),
        trailing: p.status == 'menunggu' ? null : BadgePermintaan(p.status),
        onTap: () => _buka(p),
      );

  Widget _detail(PermintaanBarang p) => ListView(
        key: ValueKey('detail-${p.id}'),
        padding: const EdgeInsets.all(24),
        children: [
          Text(p.lokasi.nama, style: Theme.of(context).textTheme.headlineSmall),
          Text('Diminta ${p.dibuatOleh} · ${_waktu(p.dibuatPada)}', style: const TextStyle(color: WarnaTani.arang600)),
          if (p.catatan != null) Text('Catatan: ${p.catatan}'),
          if (p.catatanGudang != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Align(alignment: Alignment.centerLeft, child: BadgeStatus('Dikembalikan: ${p.catatanGudang}', jenis: JenisStatus.peringatan)),
            ),
          const SizedBox(height: 24),
          if (p.status == 'menunggu')
            FormPermintaan(
              key: ValueKey('form-${p.id}'),
              permintaan: p,
              sibuk: _sibuk,
              pintasan: true,
              saatSetujui: (baris) => _putuskan(() => _api.setujuiPermintaan(p.id, baris), 'Disetujui. Permintaan ${p.lokasi.nama} diteruskan ke gudang.'),
              saatTolak: () => _tolak(p),
            )
          else ...[
            Align(alignment: Alignment.centerLeft, child: BadgePermintaan(p.status)),
            const SizedBox(height: 12),
            if (p.diputuskanOleh != null) Text('Diputuskan ${p.diputuskanOleh} · ${_waktu(p.diputuskanPada)}'),
            if (p.alasanTolak != null) Text('Alasan: ${p.alasanTolak}'),
            const SizedBox(height: 12),
            for (final b in p.baris) Padding(padding: const EdgeInsets.only(bottom: 6), child: Text(b.ringkas)),
            if (p.bisaDikembalikan) ...[
              const SizedBox(height: 16),
              Align(alignment: Alignment.centerLeft, child: OutlinedButton(onPressed: _sibuk ? null : () => _tarik(p), child: const Text('Tarik persetujuan'))),
            ],
          ],
        ],
      );
}

class _DialogAlasan extends StatefulWidget {
  const _DialogAlasan({required this.judul, required this.tombol});

  final String judul;
  final String tombol;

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

  void _selesai() {
    final t = _c.text.trim();
    if (t.isNotEmpty) Navigator.of(context).pop(t);
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.judul),
        content: SizedBox(
          width: 400,
          child: TextField(
            controller: _c,
            autofocus: true,
            maxLength: 255,
            decoration: const InputDecoration(labelText: 'Alasan'),
            onChanged: (_) => setState(() {}),
            onSubmitted: (_) => _selesai(),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _c.text.trim().isEmpty ? null : _selesai, child: Text(widget.tombol)),
        ],
      );
}
