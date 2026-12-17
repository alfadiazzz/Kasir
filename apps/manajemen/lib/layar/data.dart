import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'akun.dart';
import 'impor.dart';
import 'kategori.dart';
import 'lokasi.dart';
import 'pengaturan.dart';
import 'pelanggan.dart';
import 'perangkat.dart';
import 'produk.dart';
import 'supplier.dart';
import 'rekening.dart';
import 'tutup_kas.dart';

/// Menu Data (desain.md §5.4). Item hanya tampil kalau pengguna punya haknya.
class LayarData extends StatelessWidget {
  const LayarData({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  Widget build(BuildContext context) {
    final menu = <(IconData, String, String, String?, Widget Function())>[
      (Icons.inventory_2_outlined, 'Produk & harga', 'Katalog, satuan, barcode, harga 3 tingkat', 'katalog.lihat', () => LayarProduk(sesi: sesi)),
      (Icons.category_outlined, 'Kategori', 'Insektisida, Fungisida, Pupuk, …', 'katalog.lihat', () => LayarKategori(sesi: sesi)),
      (Icons.upload_file_outlined, 'Impor CSV/Excel', 'Katalog dan stok awal dari sistem lama', 'impor.kelola', () => const LayarImpor()),
      (Icons.groups_outlined, 'Pelanggan', 'Cari, ubah tingkat harga, riwayat belanja', 'pelanggan.lihat', () => LayarPelanggan(sesi: sesi)),
      (Icons.local_shipping_outlined, 'Supplier', 'Pemasok barang masuk gudang pusat', 'supplier.lihat', () => LayarSupplier(sesi: sesi)),
      (Icons.account_balance_outlined, 'Rekening', 'Rekening tujuan transfer pembayaran', 'rekening.lihat', () => LayarRekening(sesi: sesi)),
      (Icons.point_of_sale_outlined, 'Tutup kas', 'Kas per cabang: seharusnya, dihitung, selisih', 'kas.lihat', () => const LayarTutupKas()),
      (Icons.store_outlined, 'Lokasi', 'Gudang pusat dan cabang', 'lokasi.kelola', () => LayarLokasi(sesi: sesi)),
      (Icons.people_outline, 'Akun', 'Tambah staf, reset PIN, nonaktifkan', 'pengguna.kelola', () => const LayarAkun()),
      (Icons.devices_outlined, 'Perangkat', 'Daftarkan komputer kasir, PDA, HP', 'perangkat.kelola', () => const LayarPerangkat()),
      (Icons.tune, 'Pengaturan', 'Poin, retur, batas peringatan, struk', null, () => LayarPengaturan(sesi: sesi)),
    ];
    return ListView(
      padding: const EdgeInsets.symmetric(vertical: 16),
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(24, 0, 24, 8),
          child: Text('Data', style: Theme.of(context).textTheme.headlineSmall),
        ),
        for (final (ikon, judul, sub, hak, layar) in menu)
          if (hak == null || sesi.boleh(hak))
            ListTile(
              leading: Icon(ikon, color: WarnaTani.tanah600),
              title: Text(judul),
              subtitle: Text(sub),
              trailing: const Icon(Icons.chevron_right),
              minTileHeight: 64,
              onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => layar())),
            ),
      ],
    );
  }
}
