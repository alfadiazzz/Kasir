import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';
import 'beranda.dart';
import 'tutup_kas.dart';

final detailCabangProvider =
    FutureProvider.autoDispose.family<DetailCabang, (int, String?)>((ref, k) => ref.watch(apiManajemenProvider).detailCabang(k.$1, tanggal: k.$2));

/// Detail satu cabang untuk tanggal yang dipilih di Beranda (desain §5.2).
class LayarDetailCabang extends ConsumerWidget {
  const LayarDetailCabang({super.key, required this.lokasi, required this.nama, this.tanggal});

  final int lokasi;
  final String nama;
  final String? tanggal;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sumber = detailCabangProvider((lokasi, tanggal));
    final d = ref.watch(sumber);
    return Scaffold(
      appBar: AppBar(title: Text(nama)),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(sumber.future).then((_) {}, onError: (_) {}),
        child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.all(16), children: [
          Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 720),
              child: d.when(
                loading: () => const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator())),
                error: (e, _) => KotakGalat(e is GalatApi ? e.pesan : 'Gagal memuat cabang.', aksi: () => ref.invalidate(sumber), labelAksi: 'Coba lagi'),
                data: (x) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  KartuOmzet(x.ringkasan),
                  _Bagian('Penjualan per jam', x.perJam.isEmpty ? null : GrafikBatang([for (final (j, o) in x.perJam) DataGrafik('${'$j'.padLeft(2, '0')}.00', o, FormatTani.rupiah(o))])),
                  _Bagian(
                    'Metode bayar',
                    GrafikBatang([
                      for (final (k, label) in const [('tunai', 'Tunai'), ('transfer', 'Transfer'), ('bon', 'Bon')]) DataGrafik(label, x.metode[k] ?? 0, FormatTani.rupiah(x.metode[k] ?? 0)),
                    ]),
                  ),
                  _Bagian(
                    'Produk terlaris',
                    x.terlaris.isEmpty
                        ? null
                        : Column(children: [
                            for (final p in x.terlaris)
                              ListTile(
                                contentPadding: EdgeInsets.zero,
                                dense: true,
                                title: Text(p.nama, style: const TextStyle(fontSize: 15)),
                                subtitle: Text('${FormatTani.jumlah(p.jumlah)} ${p.satuan}'),
                                trailing: Text(FormatTani.rupiah(p.omzet), style: const TextStyle(fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka)),
                              ),
                          ]),
                  ),
                  const Padding(padding: EdgeInsets.fromLTRB(4, 24, 4, 0), child: JudulBagian('Kas')),
                  if (x.kas.isEmpty) const Padding(padding: EdgeInsets.fromLTRB(4, 8, 4, 8), child: Text('Kas belum dibuka pada tanggal ini.')),
                  for (final k in x.kas) KartuKas(k),
                ]),
              ),
            ),
          ),
        ]),
      ),
    );
  }
}

class _Bagian extends StatelessWidget {
  const _Bagian(this.judul, this.isi);

  final String judul;

  /// Null = belum ada penjualan.
  final Widget? isi;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 16),
        child: Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [JudulBagian(judul), const SizedBox(height: 8), isi ?? const Text('Belum ada penjualan.')]),
          ),
        ),
      );
}
