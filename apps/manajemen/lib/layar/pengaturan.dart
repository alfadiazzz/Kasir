import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

/// Pengaturan [usulan] yang bisa diubah owner tanpa mengubah kode.
class LayarPengaturan extends ConsumerStatefulWidget {
  const LayarPengaturan({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarPengaturan> createState() => _LayarPengaturanState();
}

class _LayarPengaturanState extends ConsumerState<LayarPengaturan> {
  late var _muat = ambilDaftar(ref, '/pengaturan');

  Future<void> _ubah(Map<String, dynamic> p) async {
    final angka = p['tipe'] == 'integer';
    final c = TextEditingController(text: '${p['nilai']}');
    final api = ref.read(klienApiProvider);
    await dialogFormulir(
      context,
      judul: p['label'] as String,
      isi: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextField(controller: c, autofocus: true, keyboardType: angka ? TextInputType.number : TextInputType.text),
          const SizedBox(height: 8),
          Text('Bawaan: ${p['bawaan']}', style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
      simpan: () async {
        final r = await jalankan(
          context,
          () => api.patch(
            '/pengaturan',
            data: {
              'nilai': {p['kunci']: c.text},
            },
          ),
          sukses: 'Pengaturan disimpan.',
        );
        if (r != null) {
          setState(() {
            _muat = ambilDaftar(ref, '/pengaturan');
          });
        }
        return r != null;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final boleh = widget.sesi.boleh('pengaturan.kelola');
    return Scaffold(
      appBar: AppBar(title: const Text('Pengaturan')),
      body: DaftarServer(
        muat: _muat,
        kosong: 'Tidak ada pengaturan.',
        item: (p) {
          final v = p['nilai'];
          final teks = p['tipe'] == 'integer' && v is int && v >= 1000 ? FormatTani.ribuan(v) : '$v';
          return ListTile(
            title: Text(p['label'] as String),
            subtitle: Text(teks),
            trailing: boleh ? const Icon(Icons.edit_outlined) : null,
            onTap: boleh ? () => _ubah(p) : null,
          );
        },
      ),
    );
  }
}
