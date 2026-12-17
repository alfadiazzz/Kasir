import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// PIN Owner/Admin → token sekali pakai untuk [aksi]. PIN salah diminta ulang di dialog yang sama
/// (server mengunci perangkat setelah beberapa kali); galat lain ditampilkan lalu null.
Future<TokenOtorisasi?> mintaTokenPin(BuildContext context, ApiKasir api,
    {required String aksi, required String keterangan, String? subjek, String judul = 'PIN Owner/Admin'}) async {
  String? galat;
  while (true) {
    if (!context.mounted) return null;
    final pin = await DialogPin.tampil(context, judul: judul, keterangan: keterangan, galat: galat);
    if (pin == null || !context.mounted) return null;
    try {
      return await api.mintaOtorisasi(pin: pin, aksi: aksi, subjek: subjek);
    } on GalatApi catch (e) {
      if (e.status == 422 && e.pesan.contains('salah')) {
        galat = e.pesan;
        continue;
      }
      if (e.status == 403) {
        galat = e.pesan; // mis. izin bon hanya Owner
        continue;
      }
      if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
      return null;
    }
  }
}

/// Minta alasan (wajib) sebelum pembatalan.
Future<String?> mintaAlasan(BuildContext context, {String judul = 'Alasan pembatalan', String lanjut = 'Lanjut ke PIN'}) =>
    showDialog<String>(context: context, builder: (_) => _DialogAlasan(judul: judul, lanjut: lanjut));

class _DialogAlasan extends StatefulWidget {
  const _DialogAlasan({required this.judul, required this.lanjut});

  final String judul;
  final String lanjut;

  @override
  State<_DialogAlasan> createState() => _DialogAlasanState();
}

class _DialogAlasanState extends State<_DialogAlasan> {
  final _c = TextEditingController();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.judul),
        content: TextField(controller: _c, autofocus: true, decoration: const InputDecoration(labelText: 'Alasan'), onChanged: (_) => setState(() {})),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
          FilledButton(onPressed: _c.text.trim().isEmpty ? null : () => Navigator.of(context).pop(_c.text.trim()), child: Text(widget.lanjut)),
        ],
      );
}

String jamMenit(DateTime d) {
  final l = d.toLocal();
  return '${l.hour.toString().padLeft(2, '0')}:${l.minute.toString().padLeft(2, '0')}';
}

String tanggalPendek(DateTime d) {
  final l = d.toLocal();
  return '${l.day.toString().padLeft(2, '0')}/${l.month.toString().padLeft(2, '0')}/${l.year}';
}
