import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';


/// Rincian selisih opname (rencana Tahap 6 B3): setujui semua, atau centang barang yang harus dihitung ulang.
/// Nilai rupiah dari server: Owner menurut harga modal, Admin menurut harga eceran.
class LayarPeriksaOpname extends ConsumerStatefulWidget {
  const LayarPeriksaOpname({super.key, required this.persetujuan});

  final Persetujuan persetujuan;

  @override
  ConsumerState<LayarPeriksaOpname> createState() => _LayarPeriksaOpnameState();
}

class _LayarPeriksaOpnameState extends ConsumerState<LayarPeriksaOpname> {
  late Future<RingkasanSelisih> _muat = _ambil();
  final _ulang = <int>{};
  bool _sibuk = false;

  Future<RingkasanSelisih> _ambil() => ref.read(apiGudangProvider).selisihOpname(widget.persetujuan.data['opname_id'] as int);

  Future<void> _putuskan(int jumlah) async {
    final n = _ulang.length;
    final catatan = TextEditingController();
    final ya = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(n == 0 ? 'Setujui semua selisih?' : 'Kembalikan $n barang?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(n == 0
              ? 'Stok $jumlah barang di ${widget.persetujuan.namaLokasi} langsung dikoreksi.'
              : 'Barang itu muncul lagi di PDA. Belum ada stok yang berubah, termasuk barang lain, sampai semuanya disetujui.'),
          if (n > 0) TextField(controller: catatan, maxLength: 255, decoration: const InputDecoration(labelText: 'Catatan untuk petugas (opsional)')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(n == 0 ? 'Setujui' : 'Kembalikan')),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    setState(() => _sibuk = true);
    final api = ref.read(apiKasirProvider);
    final id = widget.persetujuan.id;
    try {
      final isi = catatan.text.trim();
      n == 0 ? await api.setujuiOpname(id) : await api.kembalikanOpname(id, _ulang.toList()..sort(), catatan: isi.isEmpty ? null : isi);
      if (!mounted) return;
      tampilkanToast(context, n == 0 ? 'Disetujui. Stok sudah dikoreksi.' : '$n barang dikembalikan untuk dihitung ulang.');
      Navigator.pop(context);
    } on GalatApi catch (e) {
      if (!mounted) return;
      tampilkanToast(context, e.pesan, galat: true);
      // 409: sudah diputuskan orang lain, atau stoknya tidak cukup lagi dan barangnya sudah dikembalikan.
      e.status == 409 ? Navigator.pop(context) : setState(() => _sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder(
        future: _muat,
        builder: (context, snap) {
          final r = snap.data;
          return Scaffold(
            appBar: AppBar(title: Text('${widget.persetujuan.data['nomor']}')),
            body: snap.hasError
                ? StatusKosong(pesan: snap.error is GalatApi ? (snap.error! as GalatApi).pesan : 'Gagal memuat selisih.', aksi: () => setState(() => _muat = _ambil()))
                : r == null
                    ? const Center(child: CircularProgressIndicator())
                    : Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 720), child: _isi(r))),
            bottomNavigationBar: r == null || r.status != 'menunggu'
                ? null
                : SafeArea(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Center(
                        heightFactor: 1,
                        child: ConstrainedBox(
                          constraints: const BoxConstraints(maxWidth: 720),
                          child: SizedBox(
                            width: double.infinity,
                            child: _ulang.isEmpty
                                ? FilledButton(onPressed: _sibuk ? null : () => _putuskan(r.barang.length), child: const Text('Setujui semua'))
                                : OutlinedButton(
                                    style: OutlinedButton.styleFrom(foregroundColor: WarnaTani.bata600, side: const BorderSide(color: WarnaTani.bata600)),
                                    onPressed: _sibuk ? null : () => _putuskan(r.barang.length),
                                    child: Text('Kembalikan ${_ulang.length} barang'),
                                  ),
                          ),
                        ),
                      ),
                    ),
                  ),
          );
        },
      );

  Widget _isi(RingkasanSelisih r) {
    final teks = Theme.of(context).textTheme;
    return ListView(padding: const EdgeInsets.all(16), children: [
      Text('${widget.persetujuan.namaLokasi ?? '-'} · ${r.barang.length} dari ${r.dihitung} barang berselisih', style: teks.titleMedium),
      Text('Selisih bersih ${_rp(r.nilai ?? 0)} menurut ${r.dasarNilai}', style: teks.bodyMedium?.copyWith(fontFeatures: TemaTani.angka)),
      const SizedBox(height: 4),
      const Text('Centang barang yang perlu dihitung ulang.', style: TextStyle(color: WarnaTani.arang600)),
      for (final b in r.barang)
        Card(
          margin: const EdgeInsets.only(top: 12),
          clipBehavior: Clip.antiAlias,
          child: CheckboxListTile(
            value: _ulang.contains(b.produkId),
            onChanged: _sibuk || r.status != 'menunggu' ? null : (v) => setState(() => v! ? _ulang.add(b.produkId) : _ulang.remove(b.produkId)),
            title: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: Text(b.nama, style: const TextStyle(fontWeight: FontWeight.w700))),
              const SizedBox(width: 8),
              Text(b.nilai == null ? 'belum ada harga' : _rp(b.nilai!), style: const TextStyle(fontFeatures: TemaTani.angka)),
            ]),
            subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              for (final s in b.selisih) ...[
                const SizedBox(height: 6),
                BarisSelisih(selisih: s, satuan: b.satuanDasar),
                Text('Alasan: ${SelisihTanggal.labelAlasan[s.alasan] ?? '-'}${s.catatan == null ? '' : ' (${s.catatan})'}'),
              ],
              const SizedBox(height: 6),
              Text('Dihitung ${b.oleh}', style: const TextStyle(color: WarnaTani.arang600, fontSize: 13)),
            ]),
          ),
        ),
    ]);
  }

  static String _rp(int n) => n > 0 ? '+${FormatTani.rupiah(n)}' : FormatTani.rupiah(n);
}
