import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'pelanggan.dart';

final ringkasanPiutangProvider = FutureProvider<RingkasanPiutang>((ref) => ref.watch(apiKasirProvider).ringkasanPiutang());
final bonTerbukaProvider = FutureProvider.family<List<BonPelanggan>, int?>((ref, lokasi) => ref.watch(apiKasirProvider).daftarBon(lokasi: lokasi));

/// Data › Bon (Owner/Admin): total piutang, per cabang, dan daftar bon belum lunas mulai yang tertua.
class LayarBonManajemen extends ConsumerStatefulWidget {
  const LayarBonManajemen({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarBonManajemen> createState() => _LayarBonManajemenState();
}

class _LayarBonManajemenState extends ConsumerState<LayarBonManajemen> {
  int? _lokasi;

  Future<void> _buka(BonPelanggan b) async {
    final id = b.pelangganId;
    if (id == null) return;
    final api = ref.read(apiKasirProvider);
    try {
      final (p, _) = await api.detailPelanggan(id);
      if (!mounted) return;
      if (await bukaDetailPelanggan(context, api, widget.sesi, p) == true) ref.invalidate(bonTerbukaProvider(_lokasi));
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final r = ref.watch(ringkasanPiutangProvider);
    final bon = ref.watch(bonTerbukaProvider(_lokasi));
    return Scaffold(
      appBar: AppBar(title: const Text('Bon pelanggan')),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(ringkasanPiutangProvider);
          ref.invalidate(bonTerbukaProvider(_lokasi));
        },
        child: ListView(padding: const EdgeInsets.all(16), children: [
          ...r.when(
            loading: () => [const LinearProgressIndicator()],
            error: (e, _) => [KotakGalat(e is GalatApi ? e.pesan : 'Gagal memuat ringkasan.')],
            data: (x) => [
              const Text('TOTAL PIUTANG', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600)),
              AngkaBesar(FormatTani.rupiah(x.total), ukuran: 34),
              const SizedBox(height: 8),
              Wrap(spacing: 8, runSpacing: 8, children: [
                ChoiceChip(label: const Text('Semua cabang'), selected: _lokasi == null, onSelected: (_) => setState(() => _lokasi = null)),
                for (final c in x.perCabang)
                  ChoiceChip(
                    label: Text('${c.nama} · ${FormatTani.rupiah(c.sisa)} (${c.jumlahBon})'),
                    selected: _lokasi == c.lokasiId,
                    onSelected: (_) => setState(() => _lokasi = c.lokasiId),
                  ),
              ]),
            ],
          ),
          const Divider(height: 32),
          const Text('BON BELUM LUNAS · TERTUA DULU', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600)),
          ...bon.when(
            loading: () => [const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator()))],
            error: (e, _) => [KotakGalat(e is GalatApi ? e.pesan : 'Gagal memuat bon.')],
            data: (l) => l.isEmpty
                ? [const Padding(padding: EdgeInsets.all(24), child: StatusKosong(pesan: 'Tidak ada bon belum lunas.'))]
                : [
                    for (final b in [...l]..sort((a, b) => b.umurHari.compareTo(a.umurHari)))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(b.namaPelanggan ?? '-'),
                        subtitle: Text('${b.nomorTransaksi} · ${b.namaLokasi} · ${b.umurHari} hari${b.noHp != null ? ' · ${b.noHp}' : ''}'),
                        trailing: Text(FormatTani.rupiah(b.sisa), style: const TextStyle(fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka)),
                        onTap: () => _buka(b),
                      ),
                  ],
          ),
        ]),
      ),
    );
  }
}
