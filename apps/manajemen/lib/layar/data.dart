import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import 'akun.dart';
import 'bon.dart';
import 'impor.dart';
import 'kategori.dart';
import 'lokasi.dart';
import 'pengaturan.dart';
import 'pelanggan.dart';
import 'perangkat.dart';
import 'produk.dart';
import 'stok.dart';
import 'supplier.dart';
import 'rekening.dart';
import 'tutup_kas.dart';

/// Menu Data (desain.md §5.4 & Figma 10). Item hanya tampil kalau pengguna punya haknya.
class LayarData extends StatefulWidget {
  const LayarData({super.key, required this.sesi, this.denganStok = false});

  final StatusSesi sesi;

  /// Di HP menu Stok ada di sini supaya bilah bawah tetap lima; di Mac Stok ada di sidebar.
  final bool denganStok;

  @override
  State<LayarData> createState() => _LayarDataState();
}

class _LayarDataState extends State<LayarData> {
  var _pilih = 0;

  @override
  Widget build(BuildContext context) {
    final sesi = widget.sesi;
    final semua = <(IconData, String, String, String?, Widget Function())>[
      (Icons.inventory_2_outlined, 'Produk & harga', 'Katalog, satuan, barcode, harga 3 tingkat', 'katalog.lihat', () => LayarProduk(sesi: sesi)),
      (Icons.category_outlined, 'Kategori', 'Insektisida, Fungisida, Pupuk, …', 'katalog.lihat', () => LayarKategori(sesi: sesi)),
      (Icons.upload_file_outlined, 'Impor CSV/Excel', 'Katalog dan stok awal dari sistem lama', 'impor.kelola', () => const LayarImpor()),
      if (widget.denganStok) (Icons.warehouse_outlined, 'Stok', 'Barang masuk, surat jalan, permintaan, stok minimum', 'suratjalan.lihat', () => LayarStokMenu(sesi: sesi)),
      (Icons.groups_outlined, 'Pelanggan', 'Cari, tingkat harga, batas bon, poin, riwayat belanja', 'pelanggan.lihat', () => LayarPelanggan(sesi: sesi)),
      (Icons.receipt_long_outlined, 'Bon', 'Piutang per cabang, bon tertua', 'bon.laporan', () => LayarBonManajemen(sesi: sesi)),
      (Icons.local_shipping_outlined, 'Supplier', 'Pemasok barang masuk gudang pusat', 'supplier.lihat', () => LayarSupplier(sesi: sesi)),
      (Icons.account_balance_outlined, 'Rekening', 'Rekening tujuan transfer pembayaran', 'rekening.lihat', () => LayarRekening(sesi: sesi)),
      (Icons.point_of_sale_outlined, 'Tutup kas', 'Kas per cabang: seharusnya, dihitung, selisih', 'kas.lihat', () => const LayarTutupKas()),
      (Icons.store_outlined, 'Lokasi', 'Gudang pusat dan cabang', 'lokasi.kelola', () => LayarLokasi(sesi: sesi)),
      (Icons.people_outline, 'Akun', 'Tambah staf, reset PIN, nonaktifkan', 'pengguna.kelola', () => const LayarAkun()),
      (Icons.devices_outlined, 'Perangkat', 'Daftarkan komputer kasir, PDA, HP', 'perangkat.kelola', () => const LayarPerangkat()),
      (Icons.tune, 'Pengaturan', 'Poin, retur, batas peringatan, struk', null, () => LayarPengaturan(sesi: sesi)),
    ];
    final menu = [
      for (final m in semua)
        if (m.$4 == null || sesi.boleh(m.$4!)) m,
    ];

    return LayoutBuilder(
      builder: (context, constraints) {
        if (constraints.maxWidth >= 960 && menu.isNotEmpty) {
          final indeks = _pilih.clamp(0, menu.length - 1);
          final terpilih = menu[indeks];
          return Row(
            children: [
              Container(
                width: 270,
                decoration: const BoxDecoration(
                  color: WarnaTani.krem50,
                  border: Border(right: BorderSide(color: WarnaTani.arang300)),
                ),
                child: ListView(
                  padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 12),
                  children: [
                    Padding(
                      padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
                      child: Text('Data', style: Theme.of(context).textTheme.headlineSmall),
                    ),
                    for (var i = 0; i < menu.length; i++)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 4),
                        child: Material(
                          color: i == indeks ? WarnaTani.daun100 : Colors.transparent,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(10),
                            side: BorderSide(color: i == indeks ? WarnaTani.daun700 : Colors.transparent),
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: ListTile(
                            dense: true,
                            leading: Icon(menu[i].$1, color: i == indeks ? WarnaTani.daun800 : WarnaTani.tanah600),
                            title: Text(
                              menu[i].$2,
                              style: TextStyle(fontWeight: i == indeks ? FontWeight.w700 : FontWeight.w600, color: i == indeks ? WarnaTani.daun800 : WarnaTani.arang900),
                            ),
                            subtitle: Text(menu[i].$3, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12)),
                            onTap: () => setState(() => _pilih = i),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              Expanded(child: KeyedSubtree(key: ValueKey(terpilih.$2), child: terpilih.$5())),
            ],
          );
        }

        return ListView(
          padding: const EdgeInsets.symmetric(vertical: 16),
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(24, 0, 24, 8),
              child: Text('Data', style: Theme.of(context).textTheme.headlineSmall),
            ),
            for (final (ikon, judul, sub, _, layar) in menu)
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
      },
    );
  }
}
