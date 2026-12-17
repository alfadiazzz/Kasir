import 'package:material_ui/material_ui.dart';

import '../format/format.dart';
import '../model/tahap2.dart';
import '../tema/warna.dart';

/// Satu pengajuan harga cabang: produk, harga lama → baru, alasan, pemohon, dan tombol keputusan.
class KartuPersetujuan extends StatelessWidget {
  const KartuPersetujuan({super.key, required this.persetujuan, this.saatSetuju, this.saatTolak, this.sibuk = false});

  final Persetujuan persetujuan;
  /// Null = pengguna tidak berhak memutuskan (mis. Admin): tombol diganti keterangan.
  final VoidCallback? saatSetuju;
  final VoidCallback? saatTolak;
  final bool sibuk;

  @override
  Widget build(BuildContext context) {
    final d = persetujuan.data;
    final lama = d['harga_lama'] as int?;
    final baru = d['harga_baru'] as int;
    final sampai = d['berlaku_sampai'] as String?;
    return Card(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusKartu), side: const BorderSide(color: WarnaTani.arang300)),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${d['nama_produk']} (${d['satuan']})', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
          const SizedBox(height: 4),
          Text('${persetujuan.namaLokasi ?? '-'} · ${persetujuan.pemohon} · tingkat ${d['tingkat']}', style: const TextStyle(color: WarnaTani.arang600)),
          const SizedBox(height: 12),
          Text('${lama == null ? '-' : FormatTani.rupiah(lama)} → ${FormatTani.rupiah(baru)}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 20)),
          if (sampai != null) Text('Berlaku sampai $sampai', style: const TextStyle(color: WarnaTani.arang600)),
          if ((d['alasan'] as String?)?.isNotEmpty ?? false) Padding(padding: const EdgeInsets.only(top: 8), child: Text('Alasan: ${d['alasan']}')),
          const SizedBox(height: 12),
          if (saatSetuju == null && saatTolak == null)
            const Text('Hanya Owner yang dapat memutuskan.', style: TextStyle(color: WarnaTani.arang600))
          else
            Row(mainAxisAlignment: MainAxisAlignment.end, children: [
              OutlinedButton(onPressed: sibuk ? null : saatTolak, child: const Text('Tolak')),
              const SizedBox(width: 8),
              FilledButton(onPressed: sibuk ? null : saatSetuju, child: const Text('Setujui')),
            ]),
        ]),
      ),
    );
  }
}
