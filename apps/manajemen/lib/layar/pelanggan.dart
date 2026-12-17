import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';


const _tingkat = {'eceran': 'Eceran', 'langganan': 'Langganan', 'grosir': 'Grosir'};

/// Data › Pelanggan: cari, ubah data dan tingkat harga (B1: hanya Owner/Admin), riwayat belanja semua cabang.
class LayarPelanggan extends ConsumerStatefulWidget {
  const LayarPelanggan({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarPelanggan> createState() => _LayarPelangganState();
}

class _LayarPelangganState extends ConsumerState<LayarPelanggan> {
  late Future<List<Pelanggan>> _daftar = _muat('');

  Future<List<Pelanggan>> _muat(String cari) => ref.read(apiKasirProvider).daftarPelanggan(cari: cari);

  void _cari(String t) => setState(() { _daftar = _muat(t); });

  Future<void> _buka(Pelanggan p) async {
    final berubah = await showDialog<bool>(context: context, builder: (_) => _DialogPelanggan(awal: p, api: ref.read(apiKasirProvider), bolehAtur: widget.sesi.boleh('pelanggan.atur_tingkat')));
    if (berubah == true) setState(() { _daftar = _muat(''); });
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Pelanggan')),
        body: Column(children: [
          Padding(padding: const EdgeInsets.all(16), child: TextField(decoration: const InputDecoration(prefixIcon: Icon(Icons.search), hintText: 'Cari nama atau No. HP'), onChanged: _cari)),
          Expanded(
            child: FutureBuilder(
              future: _daftar,
              builder: (c, s) {
                if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat pelanggan.');
                if (!s.hasData) return const Center(child: CircularProgressIndicator());
                final l = s.data!;
                if (l.isEmpty) return const StatusKosong(pesan: 'Pelanggan tidak ditemukan.');
                return ListView(children: [
                  for (final p in l)
                    ListTile(
                      title: Text(p.nama),
                      subtitle: Text('${p.noHp ?? 'tanpa HP'}${p.alamat != null ? ' · ${p.alamat}' : ''}'),
                      trailing: BadgeStatus(_tingkat[p.tingkat] ?? p.tingkat, jenis: p.tingkat == 'eceran' ? JenisStatus.info : JenisStatus.sukses),
                      onTap: () => _buka(p),
                    ),
                ]);
              },
            ),
          ),
        ]),
      );
}

class _DialogPelanggan extends StatefulWidget {
  const _DialogPelanggan({required this.awal, required this.api, required this.bolehAtur});

  final Pelanggan awal;
  final ApiKasir api;
  final bool bolehAtur;

  @override
  State<_DialogPelanggan> createState() => _DialogPelangganState();
}

class _DialogPelangganState extends State<_DialogPelanggan> {
  late final _nama = TextEditingController(text: widget.awal.nama);
  late final _hp = TextEditingController(text: widget.awal.noHp ?? '');
  late final _alamat = TextEditingController(text: widget.awal.alamat ?? '');
  late String _tk = widget.awal.tingkat;
  late bool _aktif = widget.awal.aktif;
  List<Map<String, dynamic>>? _riwayat;
  String? _galat;
  var _sibuk = false;

  @override
  void initState() {
    super.initState();
    widget.api.detailPelanggan(widget.awal.id).then((d) {
      if (mounted) setState(() => _riwayat = d.$2);
    }).catchError((Object _) {});
  }

  @override
  void dispose() {
    _nama.dispose();
    _hp.dispose();
    _alamat.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    setState(() { _sibuk = true; _galat = null; });
    try {
      await widget.api.ubahPelanggan(widget.awal.id, {
        'nama': _nama.text.trim(),
        'no_hp': _hp.text.trim().isEmpty ? null : _hp.text.trim(),
        'alamat': _alamat.text.trim().isEmpty ? null : _alamat.text.trim(),
        if (widget.bolehAtur) ...{'tingkat': _tk, 'aktif': _aktif},
      });
      if (mounted) Navigator.of(context).pop(true);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.awal.nama),
        content: SizedBox(
          width: 460,
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
              TextField(controller: _nama, decoration: const InputDecoration(labelText: 'Nama')),
              const SizedBox(height: 8),
              TextField(controller: _hp, decoration: const InputDecoration(labelText: 'No. HP')),
              const SizedBox(height: 8),
              TextField(controller: _alamat, decoration: const InputDecoration(labelText: 'Desa / alamat')),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                isExpanded: true,
                initialValue: _tk,
                decoration: InputDecoration(labelText: 'Tingkat harga', helperText: widget.bolehAtur ? null : 'Hanya Owner/Admin yang bisa mengubah'),
                items: [for (final e in _tingkat.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: widget.bolehAtur ? (v) => setState(() => _tk = v!) : null,
              ),
              SwitchListTile(contentPadding: EdgeInsets.zero, value: _aktif, title: const Text('Aktif'), onChanged: widget.bolehAtur ? (v) => setState(() => _aktif = v) : null),
              const Divider(),
              const Text('Riwayat belanja (semua cabang)', style: TextStyle(fontWeight: FontWeight.w700)),
              if (_riwayat == null) const Padding(padding: EdgeInsets.all(8), child: LinearProgressIndicator()),
              if (_riwayat != null && _riwayat!.isEmpty) const Text('Belum ada belanja.'),
              for (final r in _riwayat ?? const <Map<String, dynamic>>[])
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text('${DateFormat('dd/MM/yyyy HH:mm').format(DateTime.parse(r['dibuat_pada'] as String).toLocal())} · ${r['lokasi']} · ${FormatTani.rupiah((r['total'] as num).toInt())}${r['status'] == 'batal' ? ' · BATAL' : ''}'),
                ),
            ]),
          ),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Tutup')),
          FilledButton(onPressed: _sibuk ? null : _simpan, child: const Text('Simpan')),
        ],
      );
}
