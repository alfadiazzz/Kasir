import 'package:material_ui/material_ui.dart';

import '../format/format.dart';
import '../model/tahap2.dart';
import '../tema/tema.dart';
import '../tema/warna.dart';
import 'komponen.dart';

/// Satu pengajuan harga cabang: produk, harga lama → baru, alasan, pemohon, dan tombol keputusan (Figma 06).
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
          Row(children: [
            const BadgeStatus('Ubah harga', jenis: JenisStatus.peringatan),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                '${persetujuan.namaLokasi ?? '-'} · ${persetujuan.pemohon}',
                style: const TextStyle(color: WarnaTani.arang600, fontSize: 13),
                overflow: TextOverflow.ellipsis,
                textAlign: TextAlign.end,
              ),
            ),
          ]),
          const SizedBox(height: 12),
          Text('${d['nama_produk']} (${d['satuan']})', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
          const SizedBox(height: 2),
          Text(
            'Tingkat ${d['tingkat']}${sampai != null ? ' · berlaku sampai $sampai' : ' · permanen'}',
            style: const TextStyle(color: WarnaTani.arang600, fontSize: 13),
          ),
          const SizedBox(height: 12),
          Wrap(crossAxisAlignment: WrapCrossAlignment.center, spacing: 8, children: [
            Text(
              lama == null ? '-' : FormatTani.rupiah(lama),
              style: const TextStyle(
                fontSize: 15,
                color: WarnaTani.arang600,
                decoration: TextDecoration.lineThrough,
                fontFeatures: TemaTani.angka,
              ),
            ),
            const Text('→', style: TextStyle(fontSize: 16, color: WarnaTani.arang600, fontWeight: FontWeight.w700)),
            Text(
              FormatTani.rupiah(baru),
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                fontSize: 22,
                color: WarnaTani.daun700,
                fontFeatures: TemaTani.angka,
              ),
            ),
          ]),
          if ((d['alasan'] as String?)?.isNotEmpty ?? false)
            Container(
              width: double.infinity,
              margin: const EdgeInsets.only(top: 12),
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: WarnaTani.krem50,
                borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
                border: Border.all(color: WarnaTani.arang300),
              ),
              child: Text('Alasan: ${d['alasan']}', style: const TextStyle(fontSize: 13)),
            ),
          const SizedBox(height: 14),
          if (saatSetuju == null && saatTolak == null)
            const Text('Hanya Owner yang dapat memutuskan.', style: TextStyle(color: WarnaTani.arang600))
          else
            Row(children: [
              Expanded(
                child: OutlinedButton(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: WarnaTani.bata600,
                    side: const BorderSide(color: WarnaTani.bata600),
                  ),
                  onPressed: sibuk ? null : saatTolak,
                  child: const Text('Tolak'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: FilledButton(onPressed: sibuk ? null : saatSetuju, child: const Text('Setujui')),
              ),
            ]),
        ]),
      ),
    );
  }
}
