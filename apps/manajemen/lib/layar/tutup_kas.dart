import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Data › Tutup kas: kas per tanggal per cabang/komputer — modal, seharusnya, dihitung, selisih (merah di atas ambang).
class LayarTutupKas extends ConsumerStatefulWidget {
  const LayarTutupKas({super.key});

  @override
  ConsumerState<LayarTutupKas> createState() => _LayarTutupKasState();
}

class _LayarTutupKasState extends ConsumerState<LayarTutupKas> {
  DateTime _tanggal = DateTime.now();
  late Future<List<SesiKas>> _daftar = _muat();

  String get _iso => '${_tanggal.year}-${_tanggal.month.toString().padLeft(2, '0')}-${_tanggal.day.toString().padLeft(2, '0')}';

  Future<List<SesiKas>> _muat() => ref.read(apiKasirProvider).daftarKas(query: {'tanggal': _iso});

  void _geser(int hari) => setState(() {
        _tanggal = _tanggal.add(Duration(days: hari));
        _daftar = _muat();
      });

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Tutup kas')),
        body: Column(children: [
          Padding(
            padding: const EdgeInsets.all(8),
            child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
              IconButton(tooltip: 'Hari sebelumnya', onPressed: () => _geser(-1), icon: const Icon(Icons.chevron_left)),
              Text('${_tanggal.day.toString().padLeft(2, '0')}-${_tanggal.month.toString().padLeft(2, '0')}-${_tanggal.year}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
              IconButton(tooltip: 'Hari berikutnya', onPressed: () => _geser(1), icon: const Icon(Icons.chevron_right)),
            ]),
          ),
          Expanded(
            child: FutureBuilder(
              future: _daftar,
              builder: (c, s) {
                if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat kas.', aksi: () => setState(() { _daftar = _muat(); }));
                if (!s.hasData) return const Center(child: CircularProgressIndicator());
                if (s.data!.isEmpty) return const StatusKosong(pesan: 'Tidak ada kas pada tanggal ini.');
                return ListView(children: [for (final k in s.data!) _KartuKas(k)]);
              },
            ),
          ),
        ]),
      );
}

class _KartuKas extends StatelessWidget {
  const _KartuKas(this.k);

  final SesiKas k;

  @override
  Widget build(BuildContext context) {
    final tutup = !k.terbuka;
    Widget baris(String l, String v, {Color? warna, bool tebal = false}) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 2),
          child: Row(children: [
            Expanded(child: Text(l)),
            Text(v, style: TextStyle(fontWeight: tebal ? FontWeight.w700 : FontWeight.w600, color: warna)),
          ]),
        );
    return Card(
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 8),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            Expanded(child: Text('${k.lokasi?.nama ?? '-'} · ${k.namaPerangkat ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16))),
            BadgeStatus(tutup ? 'Ditutup' : 'Belum ditutup', jenis: tutup ? JenisStatus.sukses : JenisStatus.peringatan),
          ]),
          const SizedBox(height: 8),
          baris('Modal awal', FormatTani.rupiah(k.modalAwal)),
          if (tutup) ...[
            baris('Seharusnya', FormatTani.rupiah(k.uangSeharusnya ?? 0)),
            baris('Dihitung', FormatTani.rupiah(k.uangDihitung ?? 0)),
            baris('Selisih', FormatTani.rupiah(k.selisih ?? 0), tebal: true, warna: k.selisihBesar ? WarnaTani.bata600 : WarnaTani.daun700),
            if (k.selisihBesar) const Padding(padding: EdgeInsets.only(top: 8), child: BadgeStatus('Selisih di atas ambang', jenis: JenisStatus.bahaya)),
          ],
        ]),
      ),
    );
  }
}
