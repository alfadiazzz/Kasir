import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

const _labelTingkat = {'eceran': 'Eceran', 'langganan': 'Langganan', 'grosir': 'Grosir'};

String labelTingkat(String t) => _labelTingkat[t] ?? t;

/// F4: cari pelanggan (nama/HP). Mengembalikan pelanggan terpilih; `Pelanggan.umum` untuk "Umum".
class HasilPilihPelanggan {
  const HasilPilihPelanggan(this.pelanggan);

  final Pelanggan? pelanggan; // null = Umum
}

class DialogCariPelanggan extends StatefulWidget {
  const DialogCariPelanggan({super.key, required this.api});

  final ApiKasir api;

  static Future<HasilPilihPelanggan?> tampil(BuildContext context, ApiKasir api) =>
      showDialog<HasilPilihPelanggan>(context: context, builder: (_) => DialogCariPelanggan(api: api));

  @override
  State<DialogCariPelanggan> createState() => _DialogCariPelangganState();
}

class _DialogCariPelangganState extends State<DialogCariPelanggan> {
  final _c = TextEditingController();
  List<Pelanggan> _hasil = const [];
  String? _galat;
  var _pencarian = 0;

  @override
  void initState() {
    super.initState();
    _cari('');
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  Future<void> _cari(String t) async {
    final no = ++_pencarian;
    try {
      final h = await widget.api.daftarPelanggan(cari: t);
      if (mounted && no == _pencarian) setState(() { _hasil = h.take(8).toList(); _galat = null; });
    } on GalatApi catch (e) {
      if (mounted && no == _pencarian) setState(() => _galat = e.pesan);
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Pilih pelanggan'),
        content: SizedBox(
          width: 460,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            TextField(controller: _c, autofocus: true, decoration: const InputDecoration(labelText: 'Nama atau No. HP', prefixIcon: Icon(Icons.search)), onChanged: _cari),
            const SizedBox(height: 8),
            if (_galat != null) KotakGalat(_galat!),
            ListTile(
              leading: const Icon(Icons.person_outline),
              title: const Text('Umum (tanpa pelanggan)'),
              subtitle: const Text('Harga Eceran'),
              onTap: () => Navigator.of(context).pop(const HasilPilihPelanggan(null)),
            ),
            Flexible(
              child: ListView(shrinkWrap: true, children: [
                for (final p in _hasil)
                  ListTile(
                    leading: const Icon(Icons.person),
                    title: Text(p.nama),
                    subtitle: Text('${p.noHp ?? 'tanpa HP'} · ${labelTingkat(p.tingkat)}'),
                    onTap: () => Navigator.of(context).pop(HasilPilihPelanggan(p)),
                  ),
              ]),
            ),
          ]),
        ),
        actions: [TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal  Esc'))],
      );
}

/// F5: pelanggan baru (form cepat). Tingkat selalu Eceran untuk staf (B1); Owner/Admin mengubahnya di Manajemen.
class DialogPelangganBaru extends StatefulWidget {
  const DialogPelangganBaru({super.key, required this.api});

  final ApiKasir api;

  static Future<Pelanggan?> tampil(BuildContext context, ApiKasir api) => showDialog<Pelanggan>(context: context, builder: (_) => DialogPelangganBaru(api: api));

  @override
  State<DialogPelangganBaru> createState() => _DialogPelangganBaruState();
}

class _DialogPelangganBaruState extends State<DialogPelangganBaru> {
  final _nama = TextEditingController();
  final _hp = TextEditingController();
  final _alamat = TextEditingController();
  String? _galat;
  var _sibuk = false;

  Future<void> _simpan() async {
    if (_nama.text.trim().isEmpty) {
      setState(() => _galat = 'Nama wajib diisi.');
      return;
    }
    setState(() { _sibuk = true; _galat = null; });
    try {
      final p = await widget.api.tambahPelanggan(
        nama: _nama.text.trim(),
        noHp: _hp.text.trim().isEmpty ? null : _hp.text.trim(),
        alamat: _alamat.text.trim().isEmpty ? null : _alamat.text.trim(),
      );
      if (mounted) Navigator.of(context).pop(p);
    } on GalatApi catch (e) {
      if (mounted) setState(() { _galat = e.pesan; _sibuk = false; });
    }
  }

  @override
  void dispose() {
    _nama.dispose();
    _hp.dispose();
    _alamat.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Pelanggan baru'),
        content: SizedBox(
          width: 420,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            if (_galat != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: KotakGalat(_galat!)),
            TextField(controller: _nama, autofocus: true, decoration: const InputDecoration(labelText: 'Nama *'), textInputAction: TextInputAction.next),
            const SizedBox(height: 8),
            TextField(controller: _hp, decoration: const InputDecoration(labelText: 'No. HP'), keyboardType: TextInputType.phone, textInputAction: TextInputAction.next),
            const SizedBox(height: 8),
            TextField(controller: _alamat, decoration: const InputDecoration(labelText: 'Desa / alamat'), onSubmitted: (_) => _simpan()),
            const SizedBox(height: 8),
            const Align(alignment: Alignment.centerLeft, child: Text('Tingkat harga: Eceran (diubah Owner/Admin di Manajemen)', style: TextStyle(color: WarnaTani.arang600))),
          ]),
        ),
        actions: [
          TextButton(onPressed: _sibuk ? null : () => Navigator.of(context).pop(), child: const Text('Batal  Esc')),
          FilledButton(onPressed: _sibuk ? null : _simpan, child: const Text('Simpan  Enter')),
        ],
      );
}
