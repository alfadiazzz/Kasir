import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../pindai_kamera.dart';
import '../umum.dart';

/// Surat jalan yang sedang menuju lokasi ini. arah: kirim (cabang menerima dari pusat) / kembali (pusat menerima retur).
class LayarDaftarTerima extends ConsumerStatefulWidget {
  const LayarDaftarTerima({super.key, required this.arah});

  final String arah;

  @override
  ConsumerState<LayarDaftarTerima> createState() => _LayarDaftarTerimaState();
}

class _LayarDaftarTerimaState extends ConsumerState<LayarDaftarTerima> {
  late Future<List<SuratJalan>> _daftar = _muat();

  Future<List<SuratJalan>> _muat() async {
    final lokasi = ref.read(sesiProvider).perangkat?.lokasi?.id;
    return (await ref.read(apiGudangProvider).daftarSuratJalan(status: 'dikirim', arah: widget.arah)).where((s) => s.tujuan.id == lokasi).toList();
  }

  @override
  Widget build(BuildContext context) => LayarPda(
        judul: widget.arah == 'kirim' ? 'Terima kiriman' : 'Terima retur cabang',
        isi: FutureBuilder(
          future: _daftar,
          builder: (_, s) {
            if (s.hasError) return KotakGalat(s.error.toString());
            if (!s.hasData) return const Center(child: CircularProgressIndicator());
            if (s.data!.isEmpty) return const StatusKosong(pesan: 'Tidak ada barang dalam perjalanan ke lokasi ini.');
            return ListView(children: [
              for (final sj in s.data!)
                ListTile(
                  leading: const Icon(LucideIcons.truck, color: WarnaTani.langit600),
                  title: Text('${sj.nomor} dari ${sj.asal.nama}'),
                  subtitle: Text('${sj.jumlahBaris ?? 0} jenis · dikirim ${tanggalPendek(sj.dikirimPada)}'),
                  trailing: const Icon(LucideIcons.chevronRight),
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LayarTerima(suratJalanId: sj.id)));
                    setState(() {
                      _daftar = _muat();
                    });
                  },
                ),
            ]);
          },
        ),
      );
}

/// Hitungan terima per produk, dalam mili satuan dasar.
class HitungTerima {
  HitungTerima({required this.produkId, required this.nama, required this.satuanDasar, required this.dikirim, this.ed});

  final int produkId;
  final String nama;
  final String satuanDasar;
  final int dikirim;
  final String? ed;
  int baik = 0;
  int rusak = 0;
  bool discan = false;
  String alasan = '';

  int get datang => baik + rusak;
  bool get selisih => discan && (datang != dikirim || rusak > 0);

  /// 0 = selisih, 1 = belum scan, 2 = cocok (urutan desain §4.3).
  int get urutan => selisih ? 0 : (!discan ? 1 : 2);

  Map<String, dynamic> keJson() => {
        'produk_id': produkId,
        'baik': Mili.keServer(baik),
        if (rusak > 0) 'rusak': Mili.keServer(rusak),
        if (alasan.trim().isNotEmpty) 'alasan': alasan.trim(),
      };
}

/// Terima kiriman (desain §4.3): scan, bandingkan dengan surat jalan, catat alasan selisih, ringkasan sebelum simpan.
class LayarTerima extends ConsumerStatefulWidget {
  const LayarTerima({super.key, required this.suratJalanId});

  final int suratJalanId;

  @override
  ConsumerState<LayarTerima> createState() => _LayarTerimaState();
}

class _LayarTerimaState extends ConsumerState<LayarTerima> {
  SuratJalan? _sj;
  final _hitung = <int, HitungTerima>{};
  final _kunci = KlienApi.kunciBaru();
  bool _menyimpan = false;

  @override
  void initState() {
    super.initState();
    ref.read(apiGudangProvider).suratJalan(widget.suratJalanId).then((sj) {
      if (!mounted) return;
      setState(() {
        _sj = sj;
        for (final b in sj.baris) {
          _hitung[b.produkId] = HitungTerima(
            produkId: b.produkId,
            nama: b.nama,
            satuanDasar: b.satuanDasar,
            dikirim: Mili.dari(b.dikirim),
            ed: b.batch.isEmpty ? null : b.batch.first.kedaluwarsa,
          );
        }
      });
    });
  }

  Future<void> _scan(String kode) async {
    final h = await coba(context, () => ref.read(apiGudangProvider).scan(kode));
    if (!mounted) return;
    if (h == null) {
      BunyiPda.gagal();
      tampilkanToast(context, 'Barcode $kode belum terdaftar.', galat: true);
      return;
    }
    final x = _hitung.putIfAbsent(h.produk.id, () {
      // Barang yang tidak ada di surat jalan = kelebihan, wajib dicatat alasannya.
      BunyiPda.gagal();
      tampilkanToast(context, '${h.produk.nama} tidak ada di surat jalan ini.', galat: true);
      return HitungTerima(produkId: h.produk.id, nama: h.produk.nama, satuanDasar: h.produk.satuanDasar.nama, dikirim: 0);
    });
    if (x.dikirim > 0) BunyiPda.berhasil();
    setState(() {
      x.discan = true;
      x.baik += Mili.dari(h.satuan.faktor);
    });
  }

  Future<void> _ubah(HitungTerima x) async {
    var baik = x.baik;
    var rusak = x.rusak;
    final alasan = TextEditingController(text: x.alasan);
    final ok = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, atur) => Padding(
          padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.viewInsetsOf(ctx).bottom + 16),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text(x.nama, style: Theme.of(ctx).textTheme.titleLarge),
            Text('Dikirim ${Mili.teks(x.dikirim)} ${x.satuanDasar}${x.ed != null ? ' · ${teksEd(x.ed)}' : ''}'),
            const SizedBox(height: 12),
            const Text('Diterima baik'),
            PenghitungJumlah(mili: baik, boleh0: true, desimal: true, satuan: x.satuanDasar, onUbah: (v) => atur(() => baik = v)),
            const Text('Rusak'),
            PenghitungJumlah(mili: rusak, boleh0: true, desimal: true, satuan: x.satuanDasar, onUbah: (v) => atur(() => rusak = v)),
            TextField(controller: alasan, decoration: const InputDecoration(labelText: 'Alasan selisih (kurang / lebih / rusak)')),
            const SizedBox(height: 16),
            SizedBox(height: UkuranTani.tombolUtamaPda, child: FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Simpan catatan'))),
          ]),
        ),
      ),
    );
    if (ok != true) return;
    setState(() {
      x
        ..baik = baik
        ..rusak = rusak
        ..alasan = alasan.text
        ..discan = true;
    });
  }

  Future<void> _selesai() async {
    final semua = _hitung.values.toList();
    for (final x in semua) {
      x.discan = true; // yang belum di-scan dianggap tidak datang
    }
    final selisih = semua.where((x) => x.selisih).toList();
    final tanpaAlasan = selisih.where((x) => x.alasan.trim().isEmpty).toList();
    setState(() {});
    if (tanpaAlasan.isNotEmpty) {
      BunyiPda.gagal();
      tampilkanToast(context, 'Catat alasan selisih untuk ${tanpaAlasan.first.nama}.', galat: true);
      return;
    }
    final ya = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(selisih.isEmpty ? 'Semua cocok' : '${selisih.length} barang selisih'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          for (final x in selisih) Text('• ${x.nama}: dikirim ${Mili.teks(x.dikirim)}, datang ${Mili.teks(x.datang)}${x.rusak > 0 ? ' (rusak ${Mili.teks(x.rusak)})' : ''}'),
          const SizedBox(height: 8),
          const Text('Stok lokasi ini bertambah sebesar yang diterima. Selisih diteruskan ke Admin.'),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Periksa lagi')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Simpan')),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    setState(() => _menyimpan = true);
    final hasil = await coba(context, () => ref.read(apiGudangProvider).terimaSuratJalan(widget.suratJalanId, [for (final x in semua) x.keJson()], kunci: _kunci));
    if (!mounted) return;
    setState(() => _menyimpan = false);
    if (hasil == null) return;
    BunyiPda.berhasil();
    tampilkanToast(context, '${hasil.nomor} diterima.');
    Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    final sj = _sj;
    final daftar = _hitung.values.toList()..sort((a, b) => a.urutan.compareTo(b.urutan));
    final cocok = daftar.where((x) => x.urutan == 2).length;
    return LayarPda(
      judul: sj == null ? 'Terima kiriman' : '${sj.nomor} dari ${sj.asal.nama}',
      isi: sj == null
          ? const Center(child: CircularProgressIndicator())
          : Column(children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
                child: Align(alignment: Alignment.centerLeft, child: Text('${sj.baris.length} jenis · $cocok sudah cocok')),
              ),
              Padding(padding: const EdgeInsets.all(12), child: KolomScan(kamera: pindaiKamera, onScan: _scan)),
              const Divider(height: 1),
              Expanded(
                child: ListView.separated(
                  itemCount: daftar.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (_, i) {
                    final x = daftar[i];
                    final (ikon, warna) = switch (x.urutan) {
                      0 => (LucideIcons.triangleAlert, WarnaTani.gabah500),
                      1 => (LucideIcons.circle, WarnaTani.arang600),
                      _ => (LucideIcons.circleCheck, WarnaTani.daun700),
                    };
                    return ListTile(
                      leading: Icon(ikon, color: warna),
                      title: Text(x.nama),
                      subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(x.discan
                            ? 'dikirim ${Mili.teks(x.dikirim)} · diterima ${Mili.teks(x.baik)}${x.rusak > 0 ? ' · rusak ${Mili.teks(x.rusak)}' : ''}'
                            : 'dikirim ${Mili.teks(x.dikirim)} · belum scan'),
                        if (x.ed != null) Text(teksEd(x.ed)),
                        if (x.selisih)
                          Align(
                            alignment: Alignment.centerLeft,
                            child: TextButton(onPressed: () => _ubah(x), child: Text(x.alasan.isEmpty ? 'Catat alasan selisih' : 'Alasan: ${x.alasan}')),
                          ),
                      ]),
                      onTap: () => _ubah(x),
                    );
                  },
                ),
              ),
            ]),
      bawah: TombolBawah(label: 'SELESAI & SIMPAN', onPressed: sj == null ? null : _selesai, memuat: _menyimpan),
    );
  }
}
