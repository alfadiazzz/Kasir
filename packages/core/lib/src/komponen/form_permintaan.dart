import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../model/tahap3.dart';
import '../tema/tema.dart';
import '../tema/warna.dart';
import '../format/format.dart';
import 'komponen.dart';
import 'pda.dart';

/// Status permintaan barang, sama di ketiga aplikasi.
class BadgePermintaan extends StatelessWidget {
  const BadgePermintaan(this.status, {super.key});

  final String status;

  @override
  Widget build(BuildContext context) {
    final (teks, jenis) = switch (status) {
      'menunggu' => ('Menunggu toko pusat', JenisStatus.peringatan),
      'disetujui' => ('Disetujui', JenisStatus.info),
      'diproses' => ('Diproses', JenisStatus.info),
      'selesai' => ('Diterima', JenisStatus.sukses),
      _ => ('Ditolak', JenisStatus.bahaya),
    };
    return BadgeStatus(teks, jenis: jenis);
  }
}

/// Menyetujui permintaan cabang: jumlah per barang bisa diubah, 0 = tidak diberikan (Kasir Toko Pusat dan Admin).
/// Beri key per permintaan supaya isian tidak terbawa ke permintaan lain.
class FormPermintaan extends StatefulWidget {
  const FormPermintaan({super.key, required this.permintaan, required this.saatSetujui, required this.saatTolak, this.sibuk = false, this.pintasan = false});

  final PermintaanBarang permintaan;

  /// {id, jumlah} untuk semua baris.
  final ValueChanged<List<Map<String, dynamic>>> saatSetujui;
  final VoidCallback saatTolak;
  final bool sibuk;

  /// F12 = setujui (Kasir).
  final bool pintasan;

  @override
  State<FormPermintaan> createState() => _FormPermintaanState();
}

class _FormPermintaanState extends State<FormPermintaan> {
  late final List<TextEditingController> _isi = [for (final b in _baris) TextEditingController(text: _usul(b))];

  List<BarisPermintaan> get _baris => widget.permintaan.baris;

  /// Yang diminta, atau sebanyak satuan utuh yang masih ada di pusat.
  static String _usul(BarisPermintaan b) {
    final diminta = Mili.dari(b.jumlah);
    final sisa = Mili.dari(b.sisaPusat ?? '0');
    if (b.sisaPusat == null || _dasar(b, diminta) <= sisa) return Mili.teks(diminta).replaceAll('.', '');
    return sisa <= 0 ? '0' : '${sisa ~/ Mili.dari(b.faktor)}';
  }

  static int _dasar(BarisPermintaan b, int mili) => mili * Mili.dari(b.faktor) ~/ 1000;

  /// null = bukan angka; kosong dianggap 0.
  int? _mili(int i) {
    final t = _isi[i].text.trim();
    if (t.isEmpty) return 0;
    final j = FormatTani.bacaJumlah(t);
    return j == null ? null : Mili.dari(j);
  }

  /// Barang yang sama bisa muncul di beberapa baris dengan satuan berbeda.
  bool _melebihi(int i) {
    final sisa = _baris[i].sisaPusat;
    if (sisa == null || (_mili(i) ?? 0) == 0) return false;
    var total = 0;
    for (var x = 0; x < _baris.length; x++) {
      if (_baris[x].produkId == _baris[i].produkId) total += _dasar(_baris[x], _mili(x) ?? 0);
    }
    return total > Mili.dari(sisa);
  }

  bool get _bisa {
    final semua = [for (var i = 0; i < _baris.length; i++) _mili(i)];
    return !widget.sibuk && semua.every((m) => m != null) && semua.any((m) => m! > 0);
  }

  void _setujui() {
    if (!_bisa) return;
    widget.saatSetujui([
      for (var i = 0; i < _baris.length; i++) {'id': _baris[i].id, 'jumlah': Mili.keServer(_mili(i)!)},
    ]);
  }

  @override
  void dispose() {
    for (final c in _isi) {
      c.dispose();
    }
    super.dispose();
  }

  static const _judul = TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600);
  static const _angka = TextStyle(fontFeatures: TemaTani.angka);

  String _stok(String? jumlah, BarisPermintaan b) {
    if (jumlah == null) return '–';
    final m = Mili.dari(jumlah);
    return '${Mili.teks(m < 0 ? 0 : m)} ${b.satuanDasar ?? ''}'.trim();
  }

  String _diminta(BarisPermintaan b) {
    final m = Mili.dari(b.jumlah);
    final dasar = Mili.dari(b.faktor) == 1000 ? '' : ' (${Mili.teks(_dasar(b, m))} ${b.satuanDasar ?? ''})';
    return '${Mili.teks(m)} ${b.satuan}$dasar';
  }

  Widget _kolom(int i) => SizedBox(
        width: 130,
        child: TextField(
          key: Key('setujui-${_baris[i].id}'),
          controller: _isi[i],
          autofocus: widget.pintasan && i == 0,
          textAlign: TextAlign.right,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          textInputAction: TextInputAction.next,
          decoration: InputDecoration(suffixText: _baris[i].satuan, errorText: _mili(i) == null ? 'Bukan angka' : null, isDense: true),
          onChanged: (_) => setState(() {}),
        ),
      );

  Widget _peringatan(int i) => _melebihi(i)
      ? const Padding(
          padding: EdgeInsets.only(top: 4),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(LucideIcons.triangleAlert, size: 14, color: WarnaTani.bata600),
            SizedBox(width: 4),
            Flexible(child: Text('Melebihi sisa pusat', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: WarnaTani.bata600))),
          ]),
        )
      : const SizedBox.shrink();

  Widget _barisLebar(int i) {
    final b = _baris[i];
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(children: [
        Expanded(
          flex: 3,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(b.nama, style: const TextStyle(fontWeight: FontWeight.w600)),
            _peringatan(i),
          ]),
        ),
        Expanded(flex: 2, child: Text(_diminta(b), textAlign: TextAlign.right, style: _angka)),
        Expanded(flex: 2, child: Text(_stok(b.stokCabang, b), textAlign: TextAlign.right, style: _angka)),
        Expanded(flex: 2, child: Text(_stok(b.sisaPusat, b), textAlign: TextAlign.right, style: _angka)),
        const SizedBox(width: 16),
        _kolom(i),
      ]),
    );
  }

  Widget _barisSempit(int i) {
    final b = _baris[i];
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(b.nama, style: const TextStyle(fontWeight: FontWeight.w600)),
            Text('Diminta ${_diminta(b)}', style: _angka),
            Text('Stok cabang ${_stok(b.stokCabang, b)} · Sisa pusat ${_stok(b.sisaPusat, b)}', style: const TextStyle(fontSize: 12, color: WarnaTani.arang600, fontFeatures: TemaTani.angka)),
            _peringatan(i),
          ]),
        ),
        const SizedBox(width: 12),
        _kolom(i),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) => CallbackShortcuts(
        bindings: {if (widget.pintasan) const SingleActivator(LogicalKeyboardKey.f12): _setujui},
        child: LayoutBuilder(
          builder: (_, ukuran) {
            final lebar = ukuran.maxWidth >= 640;
            return Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
              if (lebar) ...[
                const Row(children: [
                  Expanded(flex: 3, child: Text('Barang', style: _judul)),
                  Expanded(flex: 2, child: Text('Diminta', textAlign: TextAlign.right, style: _judul)),
                  Expanded(flex: 2, child: Text('Stok cabang', textAlign: TextAlign.right, style: _judul)),
                  Expanded(flex: 2, child: Text('Sisa pusat', textAlign: TextAlign.right, style: _judul)),
                  SizedBox(width: 16),
                  SizedBox(width: 130, child: Text('Disetujui', textAlign: TextAlign.right, style: _judul)),
                ]),
                const Divider(),
              ],
              for (var i = 0; i < _baris.length; i++) lebar ? _barisLebar(i) : _barisSempit(i),
              const SizedBox(height: 8),
              const Text(
                'Isi 0 kalau tidak diberikan. Barang yang disetujui dikunci untuk cabang dan tidak bisa dijual di toko.',
                style: TextStyle(fontSize: 12, color: WarnaTani.arang600),
              ),
              const SizedBox(height: 16),
              Wrap(alignment: WrapAlignment.end, spacing: 12, runSpacing: 8, children: [
                OutlinedButton(onPressed: widget.sibuk ? null : widget.saatTolak, child: const Text('Tolak')),
                FilledButton(onPressed: _bisa ? _setujui : null, child: Text(widget.pintasan ? 'SETUJUI  F12' : 'Setujui')),
              ]),
            ]);
          },
        ),
      );
}
