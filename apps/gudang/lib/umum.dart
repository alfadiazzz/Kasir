import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Menjalankan panggilan API; galat ditampilkan sebagai toast merah + bunyi gagal, hasil null.
Future<T?> coba<T>(BuildContext context, Future<T> Function() f) async {
  try {
    return await f();
  } on GalatApi catch (e) {
    BunyiPda.gagal();
    if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
    return null;
  }
}

/// Satu baris barang yang sudah di-scan (jumlah dalam satuan [satuan], mili).
class BarisScan {
  BarisScan(this.produk, this.satuan, this.mili);

  final ProdukGudang produk;
  SatuanGudang satuan;
  int mili;

  int get miliDasar => (mili * Mili.dari(satuan.faktor)) ~/ 1000;

  Map<String, dynamic> keJson() => {'satuan_produk_id': satuan.id, 'jumlah': Mili.keServer(mili)};
}

/// Scan → tambah ke daftar (barang yang sama +1). Barcode tak dikenal → bunyi gagal + toast.
Future<void> scanKeDaftar(BuildContext context, WidgetRef ref, String kode, List<BarisScan> daftar, VoidCallback berubah) async {
  final h = await coba(context, () => ref.read(apiGudangProvider).scan(kode));
  if (!context.mounted) return;
  if (h == null) {
    BunyiPda.gagal();
    tampilkanToast(context, 'Barcode $kode belum terdaftar.', galat: true);
    return;
  }
  BunyiPda.berhasil();
  final ada = daftar.where((b) => b.produk.id == h.produk.id && b.satuan.id == h.satuan.id).firstOrNull;
  if (ada != null) {
    ada.mili += 1000;
  } else {
    daftar.insert(0, BarisScan(h.produk, h.satuan, 1000));
  }
  berubah();
}

/// Daftar barang hasil scan dengan − / jumlah / + dan hapus.
class DaftarScan extends StatelessWidget {
  const DaftarScan({super.key, required this.daftar, required this.berubah, this.keterangan});

  final List<BarisScan> daftar;
  final VoidCallback berubah;
  final String? Function(BarisScan)? keterangan;

  @override
  Widget build(BuildContext context) {
    if (daftar.isEmpty) return const StatusKosong(pesan: 'Belum ada barang. Scan barcode untuk menambah.');
    return ListView.separated(
      itemCount: daftar.length,
      separatorBuilder: (_, _) => const Divider(height: 1),
      itemBuilder: (_, i) {
        final b = daftar[i];
        final ket = keterangan?.call(b);
        return Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Expanded(child: Text(b.produk.nama, style: Theme.of(context).textTheme.titleMedium)),
              IconButton(tooltip: 'Hapus', icon: const Icon(LucideIcons.trash2), onPressed: () {
                daftar.removeAt(i);
                berubah();
              }),
            ]),
            Row(children: [
              PenghitungJumlah(mili: b.mili, satuan: b.satuan.nama, onUbah: (v) {
                b.mili = v;
                berubah();
              }),
              const SizedBox(width: 8),
              Text(b.satuan.nama),
            ]),
            if (ket != null) Text(ket, style: Theme.of(context).textTheme.bodySmall),
          ]),
        );
      },
    );
  }
}

/// Kerangka layar PDA: judul dengan lokasi + isi + tombol bawah.
class LayarPda extends StatelessWidget {
  const LayarPda({super.key, required this.judul, required this.isi, this.bawah, this.aksi});

  final String judul;
  final Widget isi;
  final Widget? bawah;
  final List<Widget>? aksi;

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(backgroundColor: WarnaTani.daun700, foregroundColor: WarnaTani.putih, title: Text(judul), actions: aksi),
        body: isi,
        bottomNavigationBar: bawah,
      );
}

String tanggalPendek(String? iso) {
  if (iso == null) return '-';
  final d = DateTime.parse(iso).toLocal();
  return '${d.day.toString().padLeft(2, '0')}/${d.month.toString().padLeft(2, '0')} ${d.hour.toString().padLeft(2, '0')}.${d.minute.toString().padLeft(2, '0')}';
}
