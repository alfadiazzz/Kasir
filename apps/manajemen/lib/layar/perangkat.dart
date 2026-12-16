import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

const _jenis = {'kasir': 'Komputer kasir', 'gudang': 'PDA gudang', 'manajemen': 'HP / Mac manajemen'};

/// Perangkat terdaftar: buat kode daftar, kode baru, cabut (prd.md §5, K-103, K-119).
class LayarPerangkat extends ConsumerStatefulWidget {
  const LayarPerangkat({super.key});

  @override
  ConsumerState<LayarPerangkat> createState() => _LayarPerangkatState();
}

class _LayarPerangkatState extends ConsumerState<LayarPerangkat> {
  late var _muat = ambilDaftar(ref, '/perangkat');

  void _ulang() => setState(() {
    _muat = ambilDaftar(ref, '/perangkat');
  });

  void _tampilkanKode(Map<String, dynamic> r) {
    final d = (r['data'] as Map).cast<String, dynamic>();
    final kode = d['kode_daftar'] as String?;
    if (kode == null || !mounted) return;
    dialogRahasia(
      context,
      judul: 'Kode daftar ${d['nama']}',
      nilai: kode,
      keterangan: 'Ketik kode ini di layar "Daftarkan perangkat" pada ${d['nama']}. Berlaku 15 menit dan hanya sekali pakai.',
    );
  }

  Future<void> _tambah() async {
    final api = ref.read(klienApiProvider);
    final lokasi = await jalankan(context, () => ambilDaftar(ref, '/lokasi'));
    if (lokasi == null || !mounted) return;
    final nama = TextEditingController();
    var jenis = 'kasir';
    int? lokasiId;
    await dialogFormulir(
      context,
      judul: 'Daftarkan perangkat baru',
      labelSimpan: 'Buat kode daftar',
      isi: StatefulBuilder(
        builder: (context, setState) => Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: nama,
              decoration: const InputDecoration(labelText: 'Nama, mis. Kasir 1 Ngawi'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: jenis,
              decoration: const InputDecoration(labelText: 'Jenis'),
              items: [for (final e in _jenis.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
              onChanged: (v) => setState(() => jenis = v!),
            ),
            if (jenis != 'manajemen') ...[
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                initialValue: lokasiId,
                decoration: const InputDecoration(labelText: 'Lokasi perangkat'),
                items: [for (final l in lokasi) DropdownMenuItem(value: l['id'] as int, child: Text(l['nama'] as String))],
                onChanged: (v) => setState(() => lokasiId = v),
              ),
            ],
          ],
        ),
      ),
      simpan: () async {
        final r = await jalankan(
          context,
          () => api.post('/perangkat', data: {'nama': nama.text, 'jenis': jenis, 'lokasi_id': jenis == 'manajemen' ? null : lokasiId}),
        );
        if (r == null) return false;
        _ulang();
        _tampilkanKode(r);
        return true;
      },
    );
  }

  Future<void> _aksi(Map<String, dynamic> p, String aksi) async {
    final api = ref.read(klienApiProvider);
    if (aksi == 'kode-baru') {
      final r = await jalankan(context, () => api.post('/perangkat/${p['id']}/kode-baru'));
      if (r != null) _tampilkanKode(r);
    } else {
      if (!await konfirmasi(context, 'Cabut ${p['nama']}? Perangkat itu langsung keluar dan harus didaftarkan ulang.', ya: 'Cabut', bahaya: true)) return;
      if (!mounted) return;
      await jalankan(context, () => api.post('/perangkat/${p['id']}/cabut'), sukses: '${p['nama']} dicabut.');
    }
    _ulang();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Perangkat')),
      floatingActionButton: FloatingActionButton.extended(onPressed: _tambah, icon: const Icon(Icons.add), label: const Text('Daftarkan')),
      body: DaftarServer(
        muat: _muat,
        kosong: 'Belum ada perangkat terdaftar.',
        item: (p) {
          final status = p['status'] as String;
          final badge = switch (status) {
            'aktif' => const BadgeStatus('Aktif'),
            'menunggu_pendaftaran' => const BadgeStatus('Menunggu didaftarkan', jenis: JenisStatus.peringatan),
            'kode_kedaluwarsa' => const BadgeStatus('Kode kedaluwarsa', jenis: JenisStatus.peringatan),
            'dicabut' => const BadgeStatus('Dicabut', jenis: JenisStatus.bahaya),
            _ => BadgeStatus(status, jenis: JenisStatus.info),
          };
          return ListTile(
            leading: Icon(switch (p['jenis']) {
              'kasir' => Icons.point_of_sale,
              'gudang' => Icons.qr_code_scanner,
              _ => Icons.phone_iphone,
            }),
            title: Text(p['nama'] as String),
            subtitle: Text(
              [_jenis[p['jenis']] ?? p['jenis'], if (p['lokasi'] != null) (p['lokasi'] as Map)['nama'], if (p['platform'] != null) p['platform']].join(' · '),
            ),
            trailing: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                badge,
                if (status != 'dicabut')
                  PopupMenuButton<String>(
                    onSelected: (a) => _aksi(p, a),
                    itemBuilder: (_) => const [
                      PopupMenuItem(value: 'kode-baru', child: Text('Buat kode daftar baru')),
                      PopupMenuItem(value: 'cabut', child: Text('Cabut perangkat')),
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
