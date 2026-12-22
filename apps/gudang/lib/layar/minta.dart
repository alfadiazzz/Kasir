import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../pindai_kamera.dart';
import '../umum.dart';

/// Minta barang ke pusat (B5a): scan + jumlah → kirim. Pusat/Admin mengubahnya jadi surat jalan.
class LayarMinta extends ConsumerStatefulWidget {
  const LayarMinta({super.key});

  @override
  ConsumerState<LayarMinta> createState() => _LayarMintaState();
}

class _LayarMintaState extends ConsumerState<LayarMinta> {
  final _daftar = <BarisScan>[];
  final _catatan = TextEditingController();
  var _kunci = KlienApi.kunciBaru();
  bool _mengirim = false;

  Future<void> _kirim() async {
    setState(() => _mengirim = true);
    final api = ref.read(apiGudangProvider);
    final p = await coba(context, () => api.mintaBarang([for (final b in _daftar) b.keJson()], catatan: _catatan.text.trim().isEmpty ? null : _catatan.text.trim(), kunci: _kunci));
    if (!mounted) return;
    setState(() => _mengirim = false);
    if (p == null) return;
    BunyiPda.berhasil();
    tampilkanToast(context, 'Permintaan terkirim ke pusat (${p.baris.length} barang).');
    setState(() {
      _daftar.clear();
      _catatan.clear();
      _kunci = KlienApi.kunciBaru();
    });
  }

  @override
  Widget build(BuildContext context) => LayarPda(
        judul: 'Minta barang',
        aksi: [
          IconButton(
            tooltip: 'Permintaan saya',
            icon: const Icon(LucideIcons.listChecks),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const _RiwayatMinta())),
          ),
        ],
        isi: Column(children: [
          Padding(
            padding: const EdgeInsets.all(12),
            child: Column(children: [
              KolomScan(kamera: pindaiKamera, onScan: (k) => scanKeDaftar(context, ref, k, _daftar, () => setState(() {}))),
              TextField(controller: _catatan, decoration: const InputDecoration(labelText: 'Catatan (opsional)')),
            ]),
          ),
          const Divider(height: 1),
          Expanded(child: DaftarScan(daftar: _daftar, berubah: () => setState(() {}))),
        ]),
        bawah: TombolBawah(label: 'KIRIM PERMINTAAN (${_daftar.length})', onPressed: _daftar.isEmpty ? null : _kirim, memuat: _mengirim),
      );
}

class _RiwayatMinta extends ConsumerWidget {
  const _RiwayatMinta();

  @override
  Widget build(BuildContext context, WidgetRef ref) => LayarPda(
        judul: 'Permintaan saya',
        isi: FutureBuilder(
          future: ref.read(apiGudangProvider).daftarPermintaan(),
          builder: (_, s) {
            if (s.hasError) return KotakGalat(s.error.toString());
            if (!s.hasData) return const Center(child: CircularProgressIndicator());
            if (s.data!.isEmpty) return const StatusKosong(pesan: 'Belum ada permintaan.');
            return ListView(children: [
              for (final p in s.data!)
                ListTile(
                  title: Text([for (final b in p.baris) '${b.nama} ${FormatTani.jumlah(b.jumlah)} ${b.satuan}'].join(', ')),
                  subtitle: Text('${tanggalPendek(p.dibuatPada)}${p.alasanTolak != null ? ' · ${p.alasanTolak}' : ''}'),
                  trailing: BadgeStatus(switch (p.status) {
                    'menunggu' => 'Menunggu',
                    'diproses' => 'Diproses',
                    'selesai' => 'Diterima',
                    _ => 'Ditolak',
                  }, jenis: switch (p.status) {
                    'menunggu' => JenisStatus.peringatan,
                    'diproses' => JenisStatus.info,
                    'selesai' => JenisStatus.sukses,
                    _ => JenisStatus.bahaya,
                  }),
                ),
            ]);
          },
        ),
      );
}
