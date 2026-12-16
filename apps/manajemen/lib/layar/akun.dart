import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

const _peran = {'owner': 'Owner', 'admin': 'Admin pusat', 'staf': 'Staf operasional'};

/// Akun pengguna: tambah, ubah, reset PIN, nonaktifkan (prd.md §5). Hanya owner.
class LayarAkun extends ConsumerStatefulWidget {
  const LayarAkun({super.key});

  @override
  ConsumerState<LayarAkun> createState() => _LayarAkunState();
}

class _LayarAkunState extends ConsumerState<LayarAkun> {
  late var _muat = ambilDaftar(ref, '/pengguna');

  void _ulang() => setState(() {
    _muat = ambilDaftar(ref, '/pengguna');
  });

  void _tampilkanPin(Map<String, dynamic> r, String nama) {
    final pin = (r['data'] as Map?)?['pin'] as String?;
    if (pin != null && mounted) {
      dialogRahasia(
        context,
        judul: 'PIN $nama',
        nilai: pin,
        keterangan: 'Berikan PIN ini langsung ke $nama. PIN tidak bisa dilihat lagi setelah jendela ini ditutup.',
      );
    }
  }

  Future<void> _form([Map<String, dynamic>? p]) async {
    final api = ref.read(klienApiProvider);
    final lokasi = await jalankan(context, () => ambilDaftar(ref, '/lokasi'));
    if (lokasi == null || !mounted) return;
    final nama = TextEditingController(text: p?['nama'] as String?);
    var peran = (p?['peran'] as String?) ?? 'staf';
    int? lokasiId = (p?['lokasi'] as Map?)?['id'] as int?;
    await dialogFormulir(
      context,
      judul: p == null ? 'Tambah akun' : 'Ubah ${p['nama']}',
      isi: StatefulBuilder(
        builder: (context, setState) => Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: nama,
              decoration: const InputDecoration(labelText: 'Nama'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: peran,
              decoration: const InputDecoration(labelText: 'Peran'),
              items: [for (final e in _peran.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
              onChanged: (v) => setState(() => peran = v!),
            ),
            if (peran == 'staf') ...[
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                initialValue: lokasiId,
                decoration: const InputDecoration(labelText: 'Lokasi kerja (wajib untuk staf)'),
                items: [for (final l in lokasi) DropdownMenuItem(value: l['id'] as int, child: Text(l['nama'] as String))],
                onChanged: (v) => setState(() => lokasiId = v),
              ),
            ],
          ],
        ),
      ),
      simpan: () async {
        final data = {'nama': nama.text, 'peran': peran, 'lokasi_id': peran == 'staf' ? lokasiId : null};
        final r = await jalankan(
          context,
          () => p == null ? api.post('/pengguna', data: data) : api.patch('/pengguna/${p['id']}', data: data),
          sukses: p == null ? 'Akun dibuat.' : 'Akun disimpan.',
        );
        if (r == null) return false;
        _ulang();
        if (p == null) _tampilkanPin(r, nama.text);
        return true;
      },
    );
  }

  Future<void> _aksi(Map<String, dynamic> p, String aksi) async {
    final api = ref.read(klienApiProvider);
    final nama = p['nama'] as String;
    if (aksi == 'reset-pin') {
      if (!await konfirmasi(context, 'Buat PIN baru untuk $nama? PIN lama langsung tidak berlaku.', ya: 'Buat PIN baru')) return;
      if (!mounted) return;
      final r = await jalankan(context, () => api.post('/pengguna/${p['id']}/reset-pin'));
      if (r != null) _tampilkanPin(r, nama);
    } else {
      final nonaktif = aksi == 'nonaktifkan';
      if (nonaktif && !await konfirmasi(context, 'Nonaktifkan $nama? Semua sesinya di perangkat mana pun langsung keluar.', ya: 'Nonaktifkan', bahaya: true)) {
        return;
      }
      if (!mounted) return;
      await jalankan(context, () => api.post('/pengguna/${p['id']}/$aksi'), sukses: nonaktif ? '$nama dinonaktifkan.' : '$nama aktif lagi.');
    }
    _ulang();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Akun')),
      floatingActionButton: FloatingActionButton.extended(onPressed: _form, icon: const Icon(Icons.person_add_alt), label: const Text('Tambah akun')),
      body: DaftarServer(
        muat: _muat,
        kosong: 'Belum ada akun.',
        item: (p) {
          final aktif = p['aktif'] as bool;
          return ListTile(
            leading: CircleAvatar(child: Text((p['nama'] as String).substring(0, 1).toUpperCase())),
            title: Text(p['nama'] as String),
            subtitle: Text([p['peran_label'], if (p['lokasi'] != null) (p['lokasi'] as Map)['nama']].join(' · ')),
            onTap: () => _form(p),
            trailing: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (!aktif) const BadgeStatus('Nonaktif', jenis: JenisStatus.bahaya),
                PopupMenuButton<String>(
                  onSelected: (a) => _aksi(p, a),
                  itemBuilder: (_) => [
                    const PopupMenuItem(value: 'reset-pin', child: Text('Reset PIN')),
                    aktif
                        ? const PopupMenuItem(value: 'nonaktifkan', child: Text('Nonaktifkan'))
                        : const PopupMenuItem(value: 'aktifkan', child: Text('Aktifkan lagi')),
                  ],
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}
