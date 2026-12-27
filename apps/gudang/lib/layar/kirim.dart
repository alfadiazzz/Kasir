import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../pindai_kamera.dart';
import '../umum.dart';

/// Draf surat jalan dari lokasi ini (pusat: kirim ke cabang + permintaan cabang; cabang: kirim balik ke pusat).
class LayarDaftarKirim extends ConsumerStatefulWidget {
  const LayarDaftarKirim({super.key});

  @override
  ConsumerState<LayarDaftarKirim> createState() => _LayarDaftarKirimState();
}

class _LayarDaftarKirimState extends ConsumerState<LayarDaftarKirim> {
  late Future<(List<SuratJalan>, List<PermintaanBarang>)> _data = _muat();

  bool get _pusat => ref.read(sesiProvider).perangkat?.lokasi?.adalahPusat ?? false;

  Future<(List<SuratJalan>, List<PermintaanBarang>)> _muat() async {
    final api = ref.read(apiGudangProvider);
    final lokasi = ref.read(sesiProvider).perangkat?.lokasi?.id;
    final draf = (await api.daftarSuratJalan(status: 'draf')).where((s) => s.asal.id == lokasi).toList();
    return (draf, _pusat ? await api.daftarPermintaan(status: 'disetujui') : <PermintaanBarang>[]);
  }

  void _segarkan() => setState(() {
        _data = _muat();
      });

  Future<void> _buka(SuratJalan sj) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LayarKirim(suratJalanId: sj.id)));
    _segarkan();
  }

  Future<void> _baru() async {
    final api = ref.read(apiGudangProvider);
    int? tujuan;
    if (_pusat) {
      final cabang = (await coba(context, api.lokasi))?.where((l) => !l.adalahPusat && l.aktif).toList();
      if (cabang == null || !mounted) return;
      tujuan = await showDialog<int>(
        context: context,
        builder: (ctx) => SimpleDialog(title: const Text('Kirim ke cabang'), children: [
          for (final c in cabang) SimpleDialogOption(padding: const EdgeInsets.all(16), onPressed: () => Navigator.pop(ctx, c.id), child: Text(c.nama)),
        ]),
      );
      if (tujuan == null || !mounted) return;
    }
    final sj = await coba(context, () => api.buatSuratJalan(tujuanId: tujuan));
    if (sj != null && mounted) await _buka(sj);
  }

  Future<void> _proses(PermintaanBarang p) async {
    final sj = await coba(context, () => ref.read(apiGudangProvider).prosesPermintaan(p.id));
    if (sj != null && mounted) await _buka(sj);
  }

  /// Gudang tidak bisa memenuhi: Toko Pusat memutuskan ulang.
  Future<void> _kembalikan(PermintaanBarang p) async {
    final c = TextEditingController();
    final catatan = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Kembalikan ke Toko Pusat?'),
        content: TextField(controller: c, autofocus: true, maxLength: 255, decoration: const InputDecoration(labelText: 'Alasan, mis. stok di rak kurang')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          ListenableBuilder(
            listenable: c,
            builder: (_, _) => FilledButton(onPressed: c.text.trim().isEmpty ? null : () => Navigator.pop(ctx, c.text.trim()), child: const Text('Kembalikan')),
          ),
        ],
      ),
    );
    if (catatan == null || !mounted) return;
    final ok = await coba(context, () async {
      await ref.read(apiGudangProvider).kembalikanPermintaan(p.id, catatan: catatan);
      return true;
    });
    if (ok == true && mounted) tampilkanToast(context, 'Permintaan ${p.lokasi.nama} dikembalikan ke Toko Pusat.');
    if (mounted) _segarkan();
  }

  @override
  Widget build(BuildContext context) {
    return LayarPda(
      judul: _pusat ? 'Kirim ke cabang' : 'Kirim balik ke pusat',
      isi: FutureBuilder(
        future: _data,
        builder: (_, s) {
          if (s.hasError) return KotakGalat(s.error.toString());
          if (!s.hasData) return const Center(child: CircularProgressIndicator());
          final (draf, minta) = s.data!;
          if (draf.isEmpty && minta.isEmpty) return const StatusKosong(pesan: 'Belum ada draf surat jalan.');
          return ListView(children: [
            for (final sj in draf)
              ListTile(
                leading: const Icon(LucideIcons.truck),
                title: Text('${sj.nomor} → ${sj.tujuan.nama}'),
                subtitle: Text('${sj.jumlahBaris ?? 0} barang direncanakan'),
                trailing: const Icon(LucideIcons.chevronRight),
                onTap: () => _buka(sj),
              ),
            if (minta.isNotEmpty) const ListTile(title: Text('Permintaan cabang yang disetujui', style: TextStyle(fontWeight: FontWeight.w700))),
            for (final p in minta)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text('${p.lokasi.nama} · ${p.baris.length} barang', style: const TextStyle(fontWeight: FontWeight.w600)),
                  for (final b in p.baris) Text('• ${b.ringkas}'),
                  if (p.diputuskanOleh != null) Text('Disetujui ${p.diputuskanOleh}', style: Theme.of(context).textTheme.bodySmall),
                  const SizedBox(height: 4),
                  Wrap(alignment: WrapAlignment.end, spacing: 8, children: [
                    if (p.bisaDikembalikan) TextButton(onPressed: () => _kembalikan(p), child: const Text('Kembalikan ke Toko Pusat')),
                    FilledButton(onPressed: () => _proses(p), child: const Text('Proses')),
                  ]),
                ]),
              ),
          ]);
        },
      ),
      bawah: TombolBawah(label: 'BUAT SURAT JALAN BARU', onPressed: _baru),
    );
  }
}

/// Scan barang yang dikirim untuk satu draf; ringkasan dulu sebelum stok asal dikurangi.
class LayarKirim extends ConsumerStatefulWidget {
  const LayarKirim({super.key, required this.suratJalanId});

  final int suratJalanId;

  @override
  ConsumerState<LayarKirim> createState() => _LayarKirimState();
}

class _LayarKirimState extends ConsumerState<LayarKirim> {
  SuratJalan? _sj;
  final _daftar = <BarisScan>[];
  final _kunci = KlienApi.kunciBaru();
  bool _mengirim = false;

  @override
  void initState() {
    super.initState();
    ref.read(apiGudangProvider).suratJalan(widget.suratJalanId).then((sj) {
      if (mounted) setState(() => _sj = sj);
    });
  }

  /// Rencana dari draf untuk barang ini (dalam satuan baris rencana), untuk tanda "beda dari rencana".
  String? _keterangan(BarisScan b) {
    final r = _sj?.baris.where((x) => x.produkId == b.produk.id).firstOrNull;
    if (r?.rencana == null) return 'Tidak ada di rencana';
    final rencanaDasar = Mili.dari(r!.rencana!) * Mili.dari(r.faktor) ~/ 1000;
    final dikirim = _daftar.where((x) => x.produk.id == b.produk.id).fold(0, (a, x) => a + x.miliDasar);
    return dikirim == rencanaDasar ? 'Sesuai rencana' : 'Rencana ${FormatTani.jumlah(r.rencana!)} ${r.satuan} — beda';
  }

  Future<void> _kirim() async {
    final sj = _sj!;
    final belum = sj.baris.where((r) => !_daftar.any((b) => b.produk.id == r.produkId)).toList();
    final ya = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Kirim ${sj.nomor}?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Ke ${sj.tujuan.nama} · ${_daftar.length} barang. Stok lokasi ini langsung berkurang (ED terdekat dulu).'),
          if (belum.isNotEmpty) ...[
            const SizedBox(height: 8),
            BadgeStatus('${belum.length} barang rencana tidak ikut', jenis: JenisStatus.peringatan),
            for (final r in belum) Text('• ${r.nama}'),
          ],
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Periksa lagi')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Kirim')),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    setState(() => _mengirim = true);
    final hasil = await coba(context, () => ref.read(apiGudangProvider).kirimSuratJalan(sj.id, [for (final b in _daftar) b.keJson()], kunci: _kunci));
    if (!mounted) return;
    setState(() => _mengirim = false);
    if (hasil == null) return;
    BunyiPda.berhasil();
    tampilkanToast(context, '${hasil.nomor} dikirim. Barang dalam perjalanan ke ${hasil.tujuan.nama}.');
    Navigator.pop(context);
  }

  Future<void> _batalDraf() async {
    final hasil = await coba(context, () => ref.read(apiGudangProvider).batalSuratJalan(widget.suratJalanId));
    if (hasil != null && mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    final sj = _sj;
    return LayarPda(
      judul: sj == null ? 'Surat jalan' : '${sj.nomor} → ${sj.tujuan.nama}',
      aksi: [IconButton(tooltip: 'Batalkan draf', icon: const Icon(LucideIcons.trash2), onPressed: sj == null ? null : _batalDraf)],
      isi: sj == null
          ? const Center(child: CircularProgressIndicator())
          : Column(children: [
              if (sj.baris.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
                  child: Text('Rencana: ${[for (final r in sj.baris) '${r.nama} ${FormatTani.jumlah(r.rencana ?? '0')} ${r.satuan}'].join(', ')}',
                      style: Theme.of(context).textTheme.bodySmall),
                ),
              Padding(padding: const EdgeInsets.all(12), child: KolomScan(kamera: pindaiKamera, onScan: (k) => scanKeDaftar(context, ref, k, _daftar, () => setState(() {})))),
              const Divider(height: 1),
              Expanded(child: DaftarScan(daftar: _daftar, berubah: () => setState(() {}), keterangan: _keterangan)),
            ]),
      bawah: TombolBawah(label: 'KIRIM (${_daftar.length})', onPressed: _daftar.isEmpty ? null : _kirim, memuat: _mengirim),
    );
  }
}
