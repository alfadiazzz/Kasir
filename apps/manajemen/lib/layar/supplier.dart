import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Data › Supplier. Owner/Admin menambah, mengubah, menonaktifkan; staf pusat menambah dari PDA.
class LayarSupplier extends ConsumerStatefulWidget {
  const LayarSupplier({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarSupplier> createState() => _LayarSupplierState();
}

class _LayarSupplierState extends ConsumerState<LayarSupplier> {
  late Future<List<Supplier>> _daftar = _ambil();

  Future<List<Supplier>> _ambil() => ref.read(apiGudangProvider).supplier(semua: true);
  void _muat() => setState(() { _daftar = _ambil(); });

  Future<void> _form([Supplier? s]) async {
    final ok = await showDialog<bool>(context: context, builder: (_) => _DialogSupplier(awal: s, api: ref.read(apiGudangProvider)));
    if (ok == true) _muat();
  }

  Future<void> _aktif(Supplier s, bool v) async {
    try {
      await ref.read(apiGudangProvider).ubahSupplier(s.id, {'aktif': v});
      _muat();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final kelola = widget.sesi.boleh('supplier.kelola');
    return Scaffold(
      appBar: AppBar(title: const Text('Supplier')),
      floatingActionButton: kelola ? FloatingActionButton.extended(onPressed: () => _form(), icon: const Icon(LucideIcons.plus), label: const Text('Tambah supplier')) : null,
      body: FutureBuilder(
        future: _daftar,
        builder: (c, s) {
          if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat supplier.', aksi: _muat);
          if (!s.hasData) return const Center(child: CircularProgressIndicator());
          if (s.data!.isEmpty) return const StatusKosong(pesan: 'Belum ada supplier.');
          return ListView(children: [
            for (final x in s.data!)
              ListTile(
                title: Text(x.nama),
                subtitle: Text([x.telepon, x.alamat].whereType<String>().join(' · ')),
                onTap: kelola ? () => _form(x) : null,
                trailing: kelola ? Switch(value: x.aktif, onChanged: (v) => _aktif(x, v)) : null,
              ),
          ]);
        },
      ),
    );
  }
}

class _DialogSupplier extends StatefulWidget {
  const _DialogSupplier({this.awal, required this.api});

  final Supplier? awal;
  final ApiGudang api;

  @override
  State<_DialogSupplier> createState() => _DialogSupplierState();
}

class _DialogSupplierState extends State<_DialogSupplier> {
  late final _nama = TextEditingController(text: widget.awal?.nama ?? '');
  late final _telp = TextEditingController(text: widget.awal?.telepon ?? '');
  late final _alamat = TextEditingController(text: widget.awal?.alamat ?? '');
  String? _galat;
  var _sibuk = false;

  @override
  void dispose() {
    _nama.dispose();
    _telp.dispose();
    _alamat.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    setState(() { _sibuk = true; _galat = null; });
    String? isi(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
    try {
      final s = widget.awal;
      if (s == null) {
        await widget.api.tambahSupplier(nama: _nama.text.trim(), telepon: isi(_telp), alamat: isi(_alamat));
      } else {
        await widget.api.ubahSupplier(s.id, {'nama': _nama.text.trim(), 'telepon': isi(_telp), 'alamat': isi(_alamat)});
      }
      if (mounted) Navigator.of(context).pop(true);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.awal == null ? 'Tambah supplier' : 'Ubah supplier'),
        content: SizedBox(
          width: 400,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
            TextField(controller: _nama, autofocus: true, decoration: const InputDecoration(labelText: 'Nama')),
            const SizedBox(height: 8),
            TextField(controller: _telp, decoration: const InputDecoration(labelText: 'Telepon (opsional)')),
            const SizedBox(height: 8),
            TextField(controller: _alamat, decoration: const InputDecoration(labelText: 'Alamat (opsional)')),
          ]),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _sibuk ? null : _simpan, child: const Text('Simpan')),
        ],
      );
}
