import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Ambil daftar `data` dari endpoint GET.
Future<List<Map<String, dynamic>>> ambilDaftar(WidgetRef ref, String jalur, {Map<String, dynamic>? query}) async {
  final r = await ref.read(klienApiProvider).get(jalur, query: query);
  return (r['data'] as List).cast<Map<String, dynamic>>();
}

/// Jalankan aksi API; tampilkan toast sukses/galat. Mengembalikan hasil atau null kalau gagal.
Future<T?> jalankan<T>(BuildContext context, Future<T> Function() aksi, {String? sukses}) async {
  try {
    final hasil = await aksi();
    if (sukses != null && context.mounted) tampilkanToast(context, sukses);
    return hasil;
  } on GalatApi catch (e) {
    if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
    return null;
  }
}

/// Kerangka daftar yang dimuat dari server, dengan tarik-untuk-muat-ulang dan status kosong/galat.
class DaftarServer extends StatelessWidget {
  const DaftarServer({super.key, required this.muat, required this.item, required this.kosong});

  final Future<List<Map<String, dynamic>>> muat;
  final Widget Function(Map<String, dynamic>) item;
  final String kosong;

  @override
  Widget build(BuildContext context) {
    return FutureBuilder(
      future: muat,
      builder: (context, snap) {
        if (snap.hasError) {
          return StatusKosong(pesan: snap.error is GalatApi ? (snap.error as GalatApi).pesan : 'Gagal memuat data.');
        }
        if (!snap.hasData) return const Center(child: CircularProgressIndicator());
        final data = snap.data!;
        if (data.isEmpty) return StatusKosong(pesan: kosong);
        return ListView.separated(
          padding: const EdgeInsets.only(bottom: 96),
          itemCount: data.length,
          separatorBuilder: (_, _) => const Divider(),
          itemBuilder: (_, i) => item(data[i]),
        );
      },
    );
  }
}

/// Dialog formulir sederhana: judul, isi, tombol Simpan yang menjalankan [simpan] (true = tutup).
Future<void> dialogFormulir(
  BuildContext context, {
  required String judul,
  required Widget isi,
  required Future<bool> Function() simpan,
  String labelSimpan = 'Simpan',
}) {
  return showDialog<void>(
    context: context,
    builder: (ctx) {
      var sibuk = false;
      return StatefulBuilder(
        builder: (ctx, setState) {
          return AlertDialog(
            title: Text(judul),
            content: SizedBox(width: 420, child: SingleChildScrollView(child: isi)),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
              FilledButton(
                onPressed: sibuk
                    ? null
                    : () async {
                        setState(() => sibuk = true);
                        final tutup = await simpan();
                        if (!ctx.mounted) return;
                        setState(() => sibuk = false);
                        if (tutup) Navigator.pop(ctx);
                      },
                child: Text(labelSimpan),
              ),
            ],
          );
        },
      );
    },
  );
}

/// Menampilkan rahasia sekali (PIN baru, kode daftar perangkat) dengan huruf besar.
Future<void> dialogRahasia(BuildContext context, {required String judul, required String nilai, required String keterangan}) {
  return showDialog<void>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(judul),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SelectableText(nilai, style: TemaTani.angkaBesar(ukuran: 40, warna: WarnaTani.arang900).copyWith(letterSpacing: 6)),
          const SizedBox(height: 12),
          Text(keterangan),
        ],
      ),
      actions: [FilledButton(onPressed: () => Navigator.pop(ctx), child: const Text('Sudah dicatat'))],
    ),
  );
}

Future<bool> konfirmasi(BuildContext context, String pertanyaan, {String ya = 'Ya', bool bahaya = false}) async {
  final r = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      content: Text(pertanyaan),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
        FilledButton(
          style: bahaya ? FilledButton.styleFrom(backgroundColor: WarnaTani.bata600) : null,
          onPressed: () => Navigator.pop(ctx, true),
          child: Text(ya),
        ),
      ],
    ),
  );
  return r ?? false;
}

String? wajib(String? v) => (v == null || v.trim().isEmpty) ? 'Wajib diisi' : null;

/// 2026-12-22, format tanggal yang diterima server.
String isoTanggal(DateTime d) => '${d.year}-${'${d.month}'.padLeft(2, '0')}-${'${d.day}'.padLeft(2, '0')}';

/// "Cabang Ngawi" → "Ngawi", untuk daftar yang isinya memang cabang.
String namaCabang(String nama) => nama.replaceFirst('Cabang ', '');

Future<void> bukaLayar(BuildContext context, Widget layar) => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => layar));

/// Judul bagian huruf besar kecil-kecil (desain §5.2).
class JudulBagian extends StatelessWidget {
  const JudulBagian(this.teks, {super.key});

  final String teks;

  @override
  Widget build(BuildContext context) => Text(teks.toUpperCase(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: WarnaTani.arang600));
}
