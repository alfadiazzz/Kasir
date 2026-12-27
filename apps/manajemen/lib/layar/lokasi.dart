import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

class LayarLokasi extends ConsumerStatefulWidget {
  const LayarLokasi({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarLokasi> createState() => _LayarLokasiState();
}

class _LayarLokasiState extends ConsumerState<LayarLokasi> {
  late var _muat = ambilDaftar(ref, '/lokasi');

  void _ulang() => setState(() {
    _muat = ambilDaftar(ref, '/lokasi');
  });

  Future<void> _form([Map<String, dynamic>? l]) async {
    final kode = TextEditingController(text: l?['kode'] as String?);
    final nama = TextEditingController(text: l?['nama'] as String?);
    final alamat = TextEditingController(text: l?['alamat'] as String?);
    final telepon = TextEditingController(text: l?['telepon'] as String?);
    final namaToko = TextEditingController(text: (l?['nama_toko'] as String?) ?? 'Toko Pusat');
    final pusat = l?['jenis'] == 'pusat';
    var melayani = pusat && ((l?['melayani_penjualan'] as bool?) ?? false);
    var aktif = (l?['aktif'] as bool?) ?? true;
    final api = ref.read(klienApiProvider);
    await dialogFormulir(
      context,
      judul: l == null ? 'Tambah cabang' : 'Ubah ${l['nama']}',
      isi: StatefulBuilder(
        builder: (context, setState) => Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (l == null) ...[
              TextField(
                controller: kode,
                textCapitalization: TextCapitalization.characters,
                decoration: const InputDecoration(labelText: 'Kode (2–5 huruf, mis. NGW)'),
              ),
              const SizedBox(height: 12),
            ],
            TextField(
              controller: nama,
              decoration: const InputDecoration(labelText: 'Nama, mis. Cabang Ngawi'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: alamat,
              decoration: const InputDecoration(labelText: 'Alamat (tercetak di struk)'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: telepon,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Telepon'),
            ),
            if (l != null && l['jenis'] == 'cabang') SwitchListTile(value: aktif, onChanged: (v) => setState(() => aktif = v), title: const Text('Aktif')),
            if (pusat) ...[
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                value: melayani,
                onChanged: (v) => setState(() => melayani = v),
                title: const Text('Melayani penjualan'),
                subtitle: const Text('Komputer kasir bisa didaftarkan di sini. Penjualan memotong stok gudang pusat, dan permintaan cabang disetujui di Kasir dulu.'),
              ),
              if (melayani) TextField(controller: namaToko, decoration: const InputDecoration(labelText: 'Nama toko (di struk dan laporan)')),
            ],
          ],
        ),
      ),
      simpan: () async {
        final r = await jalankan(
          context,
          () => l == null
              ? api.post(
                  '/lokasi',
                  data: {'kode': kode.text.trim().toUpperCase(), 'nama': nama.text, 'jenis': 'cabang', 'alamat': alamat.text, 'telepon': telepon.text},
                )
              : api.patch('/lokasi/${l['id']}', data: {
                  'nama': nama.text, 'alamat': alamat.text, 'telepon': telepon.text, 'aktif': aktif,
                  if (pusat) 'melayani_penjualan': melayani,
                  if (melayani) 'nama_toko': namaToko.text.trim(),
                }),
          sukses: l == null ? 'Cabang baru dibuat dengan stok 0.' : 'Lokasi disimpan.',
        );
        if (r != null) _ulang();
        return r != null;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final boleh = widget.sesi.boleh('lokasi.kelola');
    return Scaffold(
      appBar: AppBar(title: const Text('Lokasi')),
      floatingActionButton: boleh ? FloatingActionButton.extended(onPressed: _form, icon: const Icon(Icons.add), label: const Text('Tambah cabang')) : null,
      body: DaftarServer(
        muat: _muat,
        kosong: 'Belum ada lokasi.',
        item: (l) => ListTile(
          leading: CircleAvatar(
            backgroundColor: WarnaTani.tanah100,
            child: Text(l['kode'] as String, style: const TextStyle(fontSize: 12, color: WarnaTani.tanah600)),
          ),
          title: Text(l['nama'] as String),
          subtitle: Text([l['jenis'] == 'pusat' ? 'Gudang pusat' : 'Cabang', if (l['jenis'] == 'pusat' && l['melayani_penjualan'] == true) 'berjualan sebagai ${l['nama_toko']}', if (l['alamat'] != null) l['alamat']].join(' · ')),
          trailing: (l['aktif'] as bool) ? null : const BadgeStatus('Nonaktif', jenis: JenisStatus.bahaya),
          onTap: boleh ? () => _form(l) : null,
        ),
      ),
    );
  }
}
