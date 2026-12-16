import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

class LayarKategori extends ConsumerStatefulWidget {
  const LayarKategori({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarKategori> createState() => _LayarKategoriState();
}

class _LayarKategoriState extends ConsumerState<LayarKategori> {
  late var _muat = ambilDaftar(ref, '/kategori');

  Future<void> _form([Map<String, dynamic>? k]) async {
    final nama = TextEditingController(text: k?['nama'] as String?);
    final api = ref.read(klienApiProvider);
    await dialogFormulir(
      context,
      judul: k == null ? 'Tambah kategori' : 'Ubah kategori',
      isi: TextField(
        controller: nama,
        autofocus: true,
        decoration: const InputDecoration(labelText: 'Nama kategori'),
      ),
      simpan: () async {
        final r = await jalankan(
          context,
          () => k == null ? api.post('/kategori', data: {'nama': nama.text}) : api.patch('/kategori/${k['id']}', data: {'nama': nama.text}),
          sukses: 'Kategori disimpan.',
        );
        if (r != null) {
          setState(() {
            _muat = ambilDaftar(ref, '/kategori');
          });
        }
        return r != null;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final boleh = widget.sesi.boleh('katalog.kelola');
    return Scaffold(
      appBar: AppBar(title: const Text('Kategori')),
      floatingActionButton: boleh ? FloatingActionButton.extended(onPressed: _form, icon: const Icon(Icons.add), label: const Text('Tambah')) : null,
      body: DaftarServer(
        muat: _muat,
        kosong: 'Belum ada kategori.',
        item: (k) => ListTile(title: Text(k['nama'] as String), onTap: boleh ? () => _form(k) : null),
      ),
    );
  }
}
