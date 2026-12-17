import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';


const _tingkat = {'eceran': 'Eceran', 'langganan': 'Langganan', 'grosir': 'Grosir'};

/// Data › Pelanggan: cari, ubah data dan tingkat harga (B1: hanya Owner/Admin), batas bon (hanya Owner),
/// sisa bon & poin, bon belum lunas, riwayat poin, riwayat belanja semua cabang.
class LayarPelanggan extends ConsumerStatefulWidget {
  const LayarPelanggan({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarPelanggan> createState() => _LayarPelangganState();
}

class _LayarPelangganState extends ConsumerState<LayarPelanggan> {
  late Future<List<Pelanggan>> _daftar = _muat('');

  Future<List<Pelanggan>> _muat(String cari) => ref.read(apiKasirProvider).daftarPelanggan(cari: cari);

  void _cari(String t) => setState(() { _daftar = _muat(t); });

  Future<void> _buka(Pelanggan p) async {
    final berubah = await bukaDetailPelanggan(context, ref.read(apiKasirProvider), widget.sesi, p);
    if (berubah == true) setState(() { _daftar = _muat(''); });
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Pelanggan')),
        body: Column(children: [
          Padding(padding: const EdgeInsets.all(16), child: TextField(decoration: const InputDecoration(prefixIcon: Icon(Icons.search), hintText: 'Cari nama atau No. HP'), onChanged: _cari)),
          Expanded(
            child: FutureBuilder(
              future: _daftar,
              builder: (c, s) {
                if (s.hasError) return StatusKosong(pesan: s.error is GalatApi ? (s.error as GalatApi).pesan : 'Gagal memuat pelanggan.');
                if (!s.hasData) return const Center(child: CircularProgressIndicator());
                final l = s.data!;
                if (l.isEmpty) return const StatusKosong(pesan: 'Pelanggan tidak ditemukan.');
                return ListView(children: [
                  for (final p in l)
                    ListTile(
                      title: Text(p.nama),
                      subtitle: Text('${p.noHp ?? 'tanpa HP'}${p.alamat != null ? ' · ${p.alamat}' : ''}${p.sisaBon > 0 ? ' · Bon ${FormatTani.rupiah(p.sisaBon)}' : ''}'),
                      trailing: BadgeStatus(_tingkat[p.tingkat] ?? p.tingkat, jenis: p.tingkat == 'eceran' ? JenisStatus.info : JenisStatus.sukses),
                      onTap: () => _buka(p),
                    ),
                ]);
              },
            ),
          ),
        ]),
      );
}

/// Buka detail pelanggan dari layar lain (mis. Data › Bon). Mengembalikan true bila data diubah.
Future<bool?> bukaDetailPelanggan(BuildContext context, ApiKasir api, StatusSesi sesi, Pelanggan p) => showDialog<bool>(
      context: context,
      builder: (_) => _DialogPelanggan(awal: p, api: api, bolehAtur: sesi.boleh('pelanggan.atur_tingkat'), bolehBatas: sesi.boleh('pelanggan.atur_batas_bon')),
    );

class _DialogPelanggan extends StatefulWidget {
  const _DialogPelanggan({required this.awal, required this.api, required this.bolehAtur, required this.bolehBatas});

  final Pelanggan awal;
  final ApiKasir api;
  final bool bolehAtur;
  final bool bolehBatas;

  @override
  State<_DialogPelanggan> createState() => _DialogPelangganState();
}

class _DialogPelangganState extends State<_DialogPelanggan> {
  late final _nama = TextEditingController(text: widget.awal.nama);
  late final _hp = TextEditingController(text: widget.awal.noHp ?? '');
  late final _alamat = TextEditingController(text: widget.awal.alamat ?? '');
  late String _tk = widget.awal.tingkat;
  late bool _aktif = widget.awal.aktif;
  late final _batas = TextEditingController(text: '${widget.awal.batasBon}');
  List<Map<String, dynamic>>? _riwayat;
  DaftarBon? _bon;
  List<RiwayatPoin>? _poin;
  String? _galat;
  var _sibuk = false;

  @override
  void initState() {
    super.initState();
    widget.api.detailPelanggan(widget.awal.id).then((d) {
      if (mounted) setState(() => _riwayat = d.$2);
    }).catchError((Object _) {});
    widget.api.bonPelanggan(widget.awal.id).then((d) {
      if (mounted) setState(() => _bon = d);
    }).catchError((Object _) {});
    widget.api.poinPelanggan(widget.awal.id).then((d) {
      if (mounted) setState(() => _poin = d.$2);
    }).catchError((Object _) {});
  }

  @override
  void dispose() {
    _nama.dispose();
    _hp.dispose();
    _alamat.dispose();
    _batas.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    setState(() { _sibuk = true; _galat = null; });
    try {
      await widget.api.ubahPelanggan(widget.awal.id, {
        'nama': _nama.text.trim(),
        'no_hp': _hp.text.trim().isEmpty ? null : _hp.text.trim(),
        'alamat': _alamat.text.trim().isEmpty ? null : _alamat.text.trim(),
        if (widget.bolehAtur) ...{'tingkat': _tk, 'aktif': _aktif},
        if (widget.bolehBatas && (int.tryParse(_batas.text) ?? 0) != widget.awal.batasBon) 'batas_bon': int.tryParse(_batas.text) ?? 0,
      });
      if (mounted) Navigator.of(context).pop(true);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.awal.nama),
        content: SizedBox(
          width: 460,
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
              TextField(controller: _nama, decoration: const InputDecoration(labelText: 'Nama')),
              const SizedBox(height: 8),
              TextField(controller: _hp, decoration: const InputDecoration(labelText: 'No. HP')),
              const SizedBox(height: 8),
              TextField(controller: _alamat, decoration: const InputDecoration(labelText: 'Desa / alamat')),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                isExpanded: true,
                initialValue: _tk,
                decoration: InputDecoration(labelText: 'Tingkat harga', helperText: widget.bolehAtur ? null : 'Hanya Owner/Admin yang bisa mengubah'),
                items: [for (final e in _tingkat.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: widget.bolehAtur ? (v) => setState(() => _tk = v!) : null,
              ),
              SwitchListTile(contentPadding: EdgeInsets.zero, value: _aktif, title: const Text('Aktif'), onChanged: widget.bolehAtur ? (v) => setState(() => _aktif = v) : null),
              TextField(
                controller: _batas,
                enabled: widget.bolehBatas,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                decoration: InputDecoration(labelText: 'Batas bon', prefixText: 'Rp', helperText: widget.bolehBatas ? 'Rp0 = setiap bon perlu izin Owner' : 'Hanya Owner yang bisa mengubah'),
              ),
              const SizedBox(height: 8),
              Text('Sisa bon ${FormatTani.rupiah(_bon?.sisaBon ?? widget.awal.sisaBon)} · Poin ${FormatTani.ribuan(_bon?.saldoPoin ?? widget.awal.saldoPoin)}',
                  style: const TextStyle(fontWeight: FontWeight.w700)),
              ExpansionTile(
                tilePadding: EdgeInsets.zero,
                title: Text('Bon belum lunas (${_bon?.bon.length ?? '…'})'),
                children: [
                  for (final b in _bon?.bon ?? const <BonPelanggan>[])
                    ListTile(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      title: Text('${b.nomorTransaksi} · ${b.namaLokasi}'),
                      subtitle: Text('${DateFormat('dd/MM/yyyy').format(b.tanggal.toLocal())} · ${b.umurHari} hari · bon ${FormatTani.rupiah(b.jumlah)}'),
                      trailing: Text(FormatTani.rupiah(b.sisa), style: const TextStyle(fontWeight: FontWeight.w700)),
                    ),
                ],
              ),
              ExpansionTile(
                tilePadding: EdgeInsets.zero,
                title: const Text('Riwayat poin'),
                children: [
                  if (_poin != null && _poin!.isEmpty) const Text('Belum ada poin.'),
                  for (final r in _poin ?? const <RiwayatPoin>[])
                    ListTile(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      title: Text('${r.perubahan > 0 ? '+' : ''}${r.perubahan} · ${r.sumber} ${r.nomorTransaksi}'),
                      subtitle: Text(DateFormat('dd/MM/yyyy HH:mm').format(r.dibuatPada.toLocal())),
                      trailing: Text('Saldo ${r.saldoSetelah}'),
                    ),
                ],
              ),
              const Divider(),
              const Text('Riwayat belanja (semua cabang)', style: TextStyle(fontWeight: FontWeight.w700)),
              if (_riwayat == null) const Padding(padding: EdgeInsets.all(8), child: LinearProgressIndicator()),
              if (_riwayat != null && _riwayat!.isEmpty) const Text('Belum ada belanja.'),
              for (final r in _riwayat ?? const <Map<String, dynamic>>[])
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text('${DateFormat('dd/MM/yyyy HH:mm').format(DateTime.parse(r['dibuat_pada'] as String).toLocal())} · ${r['lokasi']} · ${FormatTani.rupiah((r['total'] as num).toInt())}${r['status'] == 'batal' ? ' · BATAL' : ''}'),
                ),
            ]),
          ),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Tutup')),
          FilledButton(onPressed: _sibuk ? null : _simpan, child: const Text('Simpan')),
        ],
      );
}
