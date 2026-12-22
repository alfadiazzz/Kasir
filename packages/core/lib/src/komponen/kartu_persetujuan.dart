import 'package:material_ui/material_ui.dart';

import '../format/format.dart';
import '../model/tahap2.dart';
import '../tema/tema.dart';
import '../tema/warna.dart';
import 'komponen.dart';

/// Satu permintaan persetujuan (Figma 06): harga cabang, bon lewat batas, retur (Tahap 4), atau opname (Tahap 6), dengan pemohon dan tombol keputusan.
class KartuPersetujuan extends StatelessWidget {
  const KartuPersetujuan({super.key, required this.persetujuan, this.saatSetuju, this.saatTolak, this.saatPeriksa, this.sibuk = false, this.pemutus = 'Owner'});

  final Persetujuan persetujuan;
  /// Null = pengguna tidak berhak memutuskan (mis. Admin): tombol diganti keterangan.
  final VoidCallback? saatSetuju;
  final VoidCallback? saatTolak;
  /// Opname: buka rincian per barang; keputusan diambil di sana, bukan di kartu.
  final VoidCallback? saatPeriksa;
  final bool sibuk;

  /// Siapa yang berhak memutuskan jenis ini (untuk keterangan bila tombol disembunyikan).
  final String pemutus;

  static const _judul = {'harga_cabang': 'Ubah harga', 'bon_lewat_batas': 'Bon lewat batas', 'retur': 'Retur', 'opname': 'Stok opname'};

  static const _gayaKecil = TextStyle(color: WarnaTani.arang600, fontSize: 13);
  static const _gayaJudul = TextStyle(fontWeight: FontWeight.w700, fontSize: 16);

  List<Widget> _harga(Map<String, dynamic> d) {
    final lama = d['harga_lama'] as int?;
    final baru = d['harga_baru'] as int;
    final sampai = d['berlaku_sampai'] as String?;
    return [
      Text('${d['nama_produk']} (${d['satuan']})', style: _gayaJudul),
      const SizedBox(height: 2),
      Text('Tingkat ${d['tingkat']}${sampai != null ? ' · berlaku sampai $sampai' : ' · permanen'}', style: _gayaKecil),
      const SizedBox(height: 12),
      Wrap(crossAxisAlignment: WrapCrossAlignment.center, spacing: 8, children: [
        Text(
          lama == null ? '-' : FormatTani.rupiah(lama),
          style: const TextStyle(fontSize: 15, color: WarnaTani.arang600, decoration: TextDecoration.lineThrough, fontFeatures: TemaTani.angka),
        ),
        const Text('→', style: TextStyle(fontSize: 16, color: WarnaTani.arang600, fontWeight: FontWeight.w700)),
        Text(FormatTani.rupiah(baru), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 22, color: WarnaTani.daun700, fontFeatures: TemaTani.angka)),
      ]),
    ];
  }

  List<Widget> _bon(Map<String, dynamic> d) => [
        Text('${d['nama_pelanggan']}', style: _gayaJudul),
        const SizedBox(height: 2),
        Text('Bon baru ${FormatTani.rupiah((d['bon'] as num).toInt())} · batas ${FormatTani.rupiah((d['batas_bon'] as num).toInt())}', style: _gayaKecil),
        const SizedBox(height: 12),
        Wrap(crossAxisAlignment: WrapCrossAlignment.center, spacing: 8, children: [
          Text('Sisa bon ${FormatTani.rupiah((d['sisa_bon'] as num).toInt())}', style: const TextStyle(fontSize: 15, color: WarnaTani.arang600, fontFeatures: TemaTani.angka)),
          const Text('→', style: TextStyle(fontSize: 16, color: WarnaTani.arang600, fontWeight: FontWeight.w700)),
          Text(FormatTani.rupiah((d['sisa_setelah'] as num).toInt()), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 22, color: WarnaTani.bata600, fontFeatures: TemaTani.angka)),
        ]),
      ];

  List<Widget> _retur(Map<String, dynamic> d) => [
        Text('Struk ${d['nomor_transaksi']}', style: _gayaJudul),
        const SizedBox(height: 2),
        Text('${d['nomor_retur']} · nilai ${FormatTani.rupiah((d['nilai'] as num).toInt())}', style: _gayaKecil),
        const SizedBox(height: 8),
        for (final b in (d['barang'] as List? ?? const []).cast<Map>())
          Text('${FormatTani.jumlah(b['jumlah'] as String)} ${b['satuan']} ${b['nama']}${b['kondisi'] == 'rusak' ? ' (rusak)' : ''}'),
        for (final x in (d['pengecualian'] as List? ?? const []).cast<String>())
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Row(children: [
              const Icon(Icons.warning_amber_rounded, size: 16, color: WarnaTani.gabah500),
              const SizedBox(width: 6),
              Expanded(child: Text(x, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600))),
            ]),
          ),
      ];

  List<Widget> _opname(Map<String, dynamic> d) => [
        Text('${d['berselisih']} barang berselisih', style: _gayaJudul),
        const SizedBox(height: 2),
        Text('${d['nomor']} · ${d['dihitung']} barang dihitung (${switch (d['cakupan']) { 'semua' => 'semua barang', 'kategori' => 'kategori ${d['kategori']}', _ => 'barang pilihan' }})', style: _gayaKecil),
      ];

  /// Untuk tab Riwayat: siapa memutuskan, kapan, dan catatannya.
  Widget _keputusan() {
    final setuju = persetujuan.status == 'disetujui';
    final waktu = persetujuan.diputuskanPada;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      BadgeStatus(setuju ? 'Disetujui' : (persetujuan.jenis == 'opname' ? 'Dikembalikan' : 'Ditolak'), jenis: setuju ? JenisStatus.sukses : JenisStatus.bahaya),
      const SizedBox(height: 6),
      Text('${persetujuan.pemutus ?? '-'}${waktu == null ? '' : ' · ${FormatTani.menurutTipe(waktu.toIso8601String(), 'waktu')}'}', style: _gayaKecil),
      if (persetujuan.catatan?.isNotEmpty ?? false) Text('Catatan: ${persetujuan.catatan}'),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final d = persetujuan.data;
    return Card(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(UkuranTani.radiusKartu), side: const BorderSide(color: WarnaTani.arang300)),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            BadgeStatus(_judul[persetujuan.jenis] ?? persetujuan.jenis, jenis: JenisStatus.peringatan),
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
          ...switch (persetujuan.jenis) { 'bon_lewat_batas' => _bon(d), 'retur' => _retur(d), 'opname' => _opname(d), _ => _harga(d) },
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
          if (persetujuan.status != 'menunggu')
            _keputusan()
          else if (saatPeriksa != null)
            SizedBox(width: double.infinity, child: FilledButton(onPressed: sibuk ? null : saatPeriksa, child: const Text('Periksa selisih')))
          else if (saatSetuju == null && saatTolak == null)
            Text('Hanya $pemutus yang dapat memutuskan.', style: const TextStyle(color: WarnaTani.arang600))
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
