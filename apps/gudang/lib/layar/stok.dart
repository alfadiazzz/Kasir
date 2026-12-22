import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../pindai_kamera.dart';
import '../umum.dart';

const _disembunyikan = 'Angka stok disembunyikan selama opname berjalan.';

/// Cek stok (prd §7.10e): scan → stok di lokasi ini dan semua lokasi, per batch ED dan kondisi.
class LayarCekStok extends ConsumerStatefulWidget {
  const LayarCekStok({super.key});

  @override
  ConsumerState<LayarCekStok> createState() => _LayarCekStokState();
}

class _LayarCekStokState extends ConsumerState<LayarCekStok> {
  HasilScan? _produk;
  (List<BatchStokInfo>, List<Map<String, dynamic>>, Map<int, String>)? _stok;

  Future<void> _scan(String kode) async {
    final api = ref.read(apiGudangProvider);
    final h = await coba(context, () => api.scan(kode));
    if (!mounted) return;
    if (h == null) {
      BunyiPda.gagal();
      tampilkanToast(context, 'Barcode $kode belum terdaftar.', galat: true);
      return;
    }
    BunyiPda.berhasil();
    final s = await coba(context, () => api.cekStok(h.produk.id));
    if (mounted) {
      setState(() {
        _produk = h;
        _stok = s;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final lokasiSaya = ref.watch(sesiProvider).perangkat?.lokasi?.id;
    final p = _produk;
    final s = _stok;
    final satuan = p?.produk.satuanDasar.nama ?? '';
    int total(Iterable<BatchStokInfo> b) => b.where((x) => x.kondisi == 'baik').fold(0, (a, x) => a + Mili.dari(x.jumlah));
    return LayarPda(
      judul: 'Cek stok',
      isi: Column(children: [
        Padding(padding: const EdgeInsets.all(12), child: KolomScan(kamera: pindaiKamera, onScan: _scan)),
        if (p != null && s != null)
          Expanded(
            child: ListView(padding: const EdgeInsets.symmetric(horizontal: 12), children: [
              Text(p.produk.nama, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 8),
              Card(
                child: ListTile(
                  title: const Text('Di lokasi ini'),
                  subtitle: s.$3.containsKey(lokasiSaya) ? const Text(_disembunyikan) : null,
                  trailing: s.$3.containsKey(lokasiSaya)
                      ? const Icon(LucideIcons.eyeOff)
                      : Text('${Mili.teks(total(s.$1.where((b) => b.lokasiId == lokasiSaya)))} $satuan', style: TemaTani.angkaBesar(ukuran: 28)),
                ),
              ),
              for (final l in s.$3.entries)
                if (l.key != lokasiSaya)
                  ListTile(contentPadding: EdgeInsets.zero, title: Text(l.value), subtitle: const Text(_disembunyikan), trailing: const Icon(LucideIcons.eyeOff)),
              for (final l in {for (final b in s.$1) b.lokasiId: b.namaLokasi}.entries) ...[
                Padding(padding: const EdgeInsets.only(top: 12), child: Text(l.value, style: Theme.of(context).textTheme.titleMedium)),
                for (final b in s.$1.where((b) => b.lokasiId == l.key))
                  ListTile(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    title: Text('${Mili.teks(Mili.dari(b.jumlah))} $satuan · ${teksEd(b.kedaluwarsa)}'),
                    trailing: b.kondisi == 'rusak'
                        ? const BadgeStatus('Rusak', jenis: JenisStatus.bahaya)
                        : (b.kedaluwarsa != null && DateTime.parse(b.kedaluwarsa!).isBefore(DateTime.now())
                            ? const BadgeStatus('Kedaluwarsa', jenis: JenisStatus.bahaya)
                            : null),
                  ),
              ],
              for (final j in s.$2)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(LucideIcons.truck, color: WarnaTani.langit600),
                  title: Text('Dalam perjalanan ke ${(j['tujuan'] as Map)['nama']}'),
                  subtitle: Text('${j['nomor']} · ${FormatTani.jumlah(j['jumlah'].toString())} $satuan'),
                ),
            ]),
          )
        else
          const Expanded(child: StatusKosong(pesan: 'Scan barang untuk melihat stoknya.')),
      ]),
    );
  }
}

enum JenisInfo { hampirEd, menipis }

/// Daftar hampir ED / stok menipis lokasi ini dengan badge status (desain §2.5).
class LayarInfoStok extends ConsumerWidget {
  const LayarInfoStok({super.key, required this.jenis});

  final JenisInfo jenis;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final api = ref.read(apiGudangProvider);
    return LayarPda(
      judul: jenis == JenisInfo.hampirEd ? 'Hampir kedaluwarsa' : 'Stok menipis',
      isi: FutureBuilder(
        future: jenis == JenisInfo.hampirEd ? api.hampirEd() : api.menipis(),
        builder: (_, s) {
          if (s.hasError) return KotakGalat(s.error.toString());
          if (!s.hasData) return const Center(child: CircularProgressIndicator());
          final (daftar, sembunyi) = s.data!;
          if (sembunyi && jenis == JenisInfo.menipis) return const StatusKosong(pesan: _disembunyikan);
          if (daftar.isEmpty) return StatusKosong(pesan: jenis == JenisInfo.hampirEd ? 'Tidak ada barang yang hampir kedaluwarsa.' : 'Tidak ada stok di bawah minimum.');
          final isi = ListView.separated(
            itemCount: daftar.length,
            separatorBuilder: (_, _) => const Divider(height: 1),
            itemBuilder: (_, i) {
              final x = daftar[i];
              final bahaya = x.status == 'lewat' || x.status == 'habis';
              return ListTile(
                title: Text(x.nama),
                subtitle: Text(jenis == JenisInfo.hampirEd
                    ? '${x.jumlah == null ? '' : '${FormatTani.jumlah(x.jumlah!)} ${x.satuanDasar} · '}${teksEd(x.kedaluwarsa)}'
                    : 'Sisa ${FormatTani.jumlah(x.jumlah ?? '0')} ${x.satuanDasar} · minimum ${FormatTani.jumlah(x.minimum ?? '0')}'),
                trailing: BadgeStatus(
                  switch (x.status) {
                    'lewat' => 'Kedaluwarsa',
                    'hampir' => '${x.sisaHari} hari lagi',
                    'habis' => 'Habis',
                    _ => 'Menipis',
                  },
                  jenis: bahaya ? JenisStatus.bahaya : JenisStatus.peringatan,
                ),
              );
            },
          );
          if (!sembunyi) return isi;
          return Column(children: [
            const ListTile(leading: Icon(LucideIcons.eyeOff), title: Text(_disembunyikan)),
            const Divider(height: 1),
            Expanded(child: isi),
          ]);
        },
      ),
    );
  }
}
