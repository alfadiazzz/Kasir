import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Stok › Barang masuk: daftar per tanggal, detail baris. Harga beli hanya tampil untuk Owner (server
/// mengirimnya hanya bila boleh `hpp.lihat`). Batalkan (B3): Owner/Admin, hari yang sama, batch masih utuh.
class LayarBarangMasuk extends ConsumerStatefulWidget {
  const LayarBarangMasuk({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarBarangMasuk> createState() => _LayarBarangMasukState();
}

class _LayarBarangMasukState extends ConsumerState<LayarBarangMasuk> {
  var _tanggal = DateTime.now();
  late Future<List<Penerimaan>> _daftar = _ambil();

  String get _iso => '${_tanggal.year}-${_tanggal.month.toString().padLeft(2, '0')}-${_tanggal.day.toString().padLeft(2, '0')}';
  Future<List<Penerimaan>> _ambil() => ref.read(apiGudangProvider).daftarPenerimaan(tanggal: _iso);
  void _muat() => setState(() { _daftar = _ambil(); });

  Future<void> _pilihTanggal() async {
    final d = await showDatePicker(context: context, initialDate: _tanggal, firstDate: DateTime(2026), lastDate: DateTime.now());
    if (d != null) {
      _tanggal = d;
      _muat();
    }
  }

  Future<void> _batalkan(Penerimaan p) async {
    final alasan = await mintaTeks(context, judul: 'Batalkan ${p.nomor}?', label: 'Alasan pembatalan', tombol: 'Batalkan penerimaan');
    if (alasan == null) return;
    try {
      await ref.read(apiGudangProvider).batalkanPenerimaan(p.id, alasan: alasan);
      if (mounted) tampilkanToast(context, '${p.nomor} dibatalkan. Stok dan HPP dikembalikan.');
      _muat();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final bolehBatal = widget.sesi.boleh('penerimaan.batalkan');
    return Scaffold(
      appBar: AppBar(title: const Text('Barang masuk'), actions: [
        TextButton.icon(onPressed: _pilihTanggal, icon: const Icon(LucideIcons.calendar), label: Text(_iso)),
      ]),
      body: FutureBuilder(
        future: _daftar,
        builder: (c, s) {
          if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat barang masuk.', aksi: _muat);
          if (!s.hasData) return const Center(child: CircularProgressIndicator());
          if (s.data!.isEmpty) return const StatusKosong(pesan: 'Tidak ada barang masuk pada tanggal ini.');
          return ListView(children: [
            for (final p in s.data!)
              ExpansionTile(
                title: Text('${p.nomor} · ${p.supplier}'),
                subtitle: Text('Faktur ${p.noFaktur} · ${p.dibuatOleh ?? '-'}${p.alasanBatal != null ? ' · ${p.alasanBatal}' : ''}'),
                trailing: p.status == 'batal'
                    ? const BadgeStatus('Batal', jenis: JenisStatus.bahaya)
                    : p.hargaBeliBelumLengkap && widget.sesi.boleh('hpp.lihat')
                        ? const BadgeStatus('Harga beli belum lengkap', jenis: JenisStatus.peringatan)
                        : null,
                children: [
                  for (final b in p.baris)
                    ListTile(
                      dense: true,
                      title: Text(b.nama),
                      subtitle: Text('${FormatTani.jumlah(b.jumlah)} ${b.satuan}${b.kedaluwarsa != null ? ' · ED ${b.kedaluwarsa}' : ''}'),
                      trailing: b.hargaBeli != null ? Text(FormatTani.rupiah(b.hargaBeli!)) : null,
                    ),
                  if (bolehBatal && p.status != 'batal')
                    Padding(
                      padding: const EdgeInsets.all(8),
                      child: Align(alignment: Alignment.centerRight, child: OutlinedButton(onPressed: () => _batalkan(p), child: const Text('Batalkan'))),
                    ),
                ],
              ),
          ]);
        },
      ),
    );
  }
}

/// Dialog satu isian teks wajib. Null = dibatalkan.
Future<String?> mintaTeks(BuildContext context, {required String judul, required String label, required String tombol, String awal = '', String? bantuan, bool angka = false}) =>
    showDialog<String>(context: context, builder: (_) => _DialogTeks(judul: judul, label: label, tombol: tombol, awal: awal, bantuan: bantuan, angka: angka));

class _DialogTeks extends StatefulWidget {
  const _DialogTeks({required this.judul, required this.label, required this.tombol, required this.awal, this.bantuan, this.angka = false});

  final String judul, label, tombol, awal;
  final String? bantuan;
  final bool angka;

  @override
  State<_DialogTeks> createState() => _DialogTeksState();
}

class _DialogTeksState extends State<_DialogTeks> {
  late final _c = TextEditingController(text: widget.awal);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.judul),
        content: SizedBox(
          width: 400,
          child: TextField(
            controller: _c,
            autofocus: true,
            keyboardType: widget.angka ? const TextInputType.numberWithOptions(decimal: true) : null,
            decoration: InputDecoration(labelText: widget.label, helperText: widget.bantuan),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          ListenableBuilder(
            listenable: _c,
            builder: (_, _) => FilledButton(onPressed: _c.text.trim().isEmpty ? null : () => Navigator.of(context).pop(_c.text.trim()), child: Text(widget.tombol)),
          ),
        ],
      );
}
