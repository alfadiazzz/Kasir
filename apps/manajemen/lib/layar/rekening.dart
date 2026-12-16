import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Data › Rekening transfer. Owner menambah, mengubah, dan menonaktifkan; Admin hanya melihat.
class LayarRekening extends ConsumerStatefulWidget {
  const LayarRekening({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarRekening> createState() => _LayarRekeningState();
}

class _LayarRekeningState extends ConsumerState<LayarRekening> {
  late Future<List<Rekening>> _daftar = ref.read(apiKasirProvider).daftarRekening();

  void _muat() => setState(() { _daftar = ref.read(apiKasirProvider).daftarRekening(); });

  Future<void> _form([Rekening? r]) async {
    final api = ref.read(apiKasirProvider);
    final ok = await showDialog<bool>(context: context, builder: (_) => _DialogRekening(awal: r, api: api));
    if (ok == true) _muat();
  }

  Future<void> _aktifkan(Rekening r, bool aktif) async {
    try {
      await ref.read(apiKasirProvider).ubahRekening(r.id, {'aktif': aktif});
      _muat();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final owner = widget.sesi.boleh('rekening.kelola');
    return Scaffold(
      appBar: AppBar(title: const Text('Rekening transfer')),
      floatingActionButton: owner ? FloatingActionButton.extended(onPressed: () => _form(), icon: const Icon(Icons.add), label: const Text('Tambah rekening')) : null,
      body: FutureBuilder(
        future: _daftar,
        builder: (c, s) {
          if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat rekening.', aksi: _muat);
          if (!s.hasData) return const Center(child: CircularProgressIndicator());
          if (s.data!.isEmpty) return const StatusKosong(pesan: 'Belum ada rekening. Tambahkan supaya kasir bisa menerima transfer.');
          return ListView(children: [
            for (final r in s.data!)
              ListTile(
                title: Text('${r.bank} · ${r.nomor}'),
                subtitle: Text(r.atasNama),
                onTap: owner ? () => _form(r) : null,
                trailing: owner
                    ? Switch(value: r.aktif, onChanged: (v) => _aktifkan(r, v))
                    : BadgeStatus(r.aktif ? 'Aktif' : 'Nonaktif', jenis: r.aktif ? JenisStatus.sukses : JenisStatus.peringatan),
              ),
          ]);
        },
      ),
    );
  }
}

class _DialogRekening extends StatefulWidget {
  const _DialogRekening({this.awal, required this.api});

  final Rekening? awal;
  final ApiKasir api;

  @override
  State<_DialogRekening> createState() => _DialogRekeningState();
}

class _DialogRekeningState extends State<_DialogRekening> {
  late final _bank = TextEditingController(text: widget.awal?.bank ?? '');
  late final _nomor = TextEditingController(text: widget.awal?.nomor ?? '');
  late final _nama = TextEditingController(text: widget.awal?.atasNama ?? '');
  String? _galat;
  var _sibuk = false;

  @override
  void dispose() {
    _bank.dispose();
    _nomor.dispose();
    _nama.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    setState(() { _sibuk = true; _galat = null; });
    try {
      final r = widget.awal;
      if (r == null) {
        await widget.api.tambahRekening(bank: _bank.text.trim(), nomor: _nomor.text.trim(), atasNama: _nama.text.trim());
      } else {
        await widget.api.ubahRekening(r.id, {'bank': _bank.text.trim(), 'nomor': _nomor.text.trim(), 'atas_nama': _nama.text.trim()});
      }
      if (mounted) Navigator.of(context).pop(true);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.awal == null ? 'Tambah rekening' : 'Ubah rekening'),
        content: SizedBox(
          width: 400,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
            TextField(controller: _bank, autofocus: true, decoration: const InputDecoration(labelText: 'Bank')),
            const SizedBox(height: 8),
            TextField(controller: _nomor, decoration: const InputDecoration(labelText: 'Nomor rekening')),
            const SizedBox(height: 8),
            TextField(controller: _nama, decoration: const InputDecoration(labelText: 'Atas nama')),
          ]),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _sibuk ? null : _simpan, child: const Text('Simpan')),
        ],
      );
}
