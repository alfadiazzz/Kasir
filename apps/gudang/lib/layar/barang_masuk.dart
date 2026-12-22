import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../pindai_kamera.dart';
import '../umum.dart';

/// Isian barang masuk yang belum terkirim. Disimpan di memori aplikasi (bukan di layar), jadi koneksi putus
/// atau keluar-masuk layar tidak menghapus isian. Kunci idempotensi tetap sampai berhasil disimpan.
class DrafMasuk {
  Supplier? supplier;
  String noFaktur = '';
  final baris = <BarisMasuk>[];
  String kunci = KlienApi.kunciBaru();

  void kosongkan() {
    supplier = null;
    noFaktur = '';
    baris.clear();
    kunci = KlienApi.kunciBaru();
  }

  Map<String, dynamic> keJson() => {
        'supplier_id': supplier!.id,
        'no_faktur': noFaktur.trim(),
        'baris': [for (final b in baris) b.keJson()],
      };
}

class BarisMasuk extends BarisScan {
  BarisMasuk(super.produk, super.satuan, super.mili);

  String? ed;
  int? hargaBeli;

  @override
  Map<String, dynamic> keJson() => {...super.keJson(), 'tgl_kedaluwarsa': ?ed, 'harga_beli_satuan': ?hargaBeli};
}

final drafMasukProvider = Provider<DrafMasuk>((ref) => DrafMasuk());

/// Barang masuk dari supplier (desain §4.4): supplier & no. faktur → scan → kartu isian → daftar → Simpan semua.
class LayarBarangMasuk extends ConsumerStatefulWidget {
  const LayarBarangMasuk({super.key});

  @override
  ConsumerState<LayarBarangMasuk> createState() => _LayarBarangMasukState();
}

class _LayarBarangMasukState extends ConsumerState<LayarBarangMasuk> {
  late final DrafMasuk d = ref.read(drafMasukProvider);
  late final _faktur = TextEditingController(text: d.noFaktur);
  bool _menyimpan = false;

  void _ubah() => setState(() {});

  Future<void> _scan(String kode) async {
    final api = ref.read(apiGudangProvider);
    var h = await coba(context, () => api.scan(kode));
    if (!mounted) return;
    if (h == null) {
      BunyiPda.gagal();
      h = await _tidakDikenal(kode);
      if (h == null || !mounted) return;
    } else {
      BunyiPda.berhasil();
    }
    final b = BarisMasuk(h.produk, h.satuan, 1000);
    if (await _isian(b) && mounted) setState(() => d.baris.insert(0, b));
  }

  /// Barcode belum terdaftar: buat produk draft atau hubungkan ke produk yang ada (desain §4.4).
  Future<HasilScan?> _tidakDikenal(String kode) async {
    final pilih = await showModalBottomSheet<String>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ListTile(title: Text('Barcode $kode belum terdaftar', style: Theme.of(ctx).textTheme.titleMedium)),
          ListTile(leading: const Icon(LucideIcons.packagePlus), title: const Text('Buat produk baru (draft)'), onTap: () => Navigator.pop(ctx, 'draft')),
          ListTile(leading: const Icon(LucideIcons.link), title: const Text('Hubungkan ke produk…'), onTap: () => Navigator.pop(ctx, 'hubungkan')),
        ]),
      ),
    );
    if (!mounted || pilih == null) return null;
    final api = ref.read(apiGudangProvider);
    if (pilih == 'draft') {
      final isi = await showDialog<(String, String, bool)>(context: context, builder: (_) => const _DialogDraft());
      if (isi == null || !mounted) return null;
      final p = await coba(context, () => api.buatProdukDraft(nama: isi.$1, satuanDasar: isi.$2, punyaKedaluwarsa: isi.$3, barcode: kode));
      return p == null ? null : HasilScan(p, p.satuan.first);
    }
    final hasil = await showDialog<(ProdukGudang, SatuanGudang)>(context: context, builder: (_) => _DialogHubungkan(api: api));
    if (hasil == null || !mounted) return null;
    final p = await coba(context, () => api.hubungkanBarcode(hasil.$1.id, satuanId: hasil.$2.id, barcode: kode));
    return p == null ? null : HasilScan(p, p.satuan.firstWhere((s) => s.id == hasil.$2.id));
  }

  /// Kartu isian: jumlah, satuan, ED (wajib bila produk ber-ED), harga beli per satuan (boleh kosong, B1).
  Future<bool> _isian(BarisMasuk b) async {
    final harga = TextEditingController(text: b.hargaBeli != null ? FormatTani.ribuan(b.hargaBeli!) : '');
    final ok = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, atur) => Padding(
          padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.viewInsetsOf(ctx).bottom + 16),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text(b.produk.nama, style: Theme.of(ctx).textTheme.titleLarge),
            if (b.produk.status == 'draft') const Padding(padding: EdgeInsets.only(top: 4), child: BadgeStatus('Produk draft', jenis: JenisStatus.peringatan)),
            const SizedBox(height: 12),
            Row(children: [
              PenghitungJumlah(mili: b.mili, satuan: b.satuan.nama, onUbah: (v) => atur(() => b.mili = v)),
              const SizedBox(width: 8),
              Expanded(
                child: DropdownButton<int>(
                  isExpanded: true,
                  value: b.satuan.id,
                  items: [for (final s in b.produk.satuan) DropdownMenuItem(value: s.id, child: Text(s.nama))],
                  onChanged: (id) => atur(() => b.satuan = b.produk.satuan.firstWhere((s) => s.id == id)),
                ),
              ),
            ]),
            if (b.produk.punyaKedaluwarsa) ...[
              const SizedBox(height: 12),
              OutlinedButton.icon(
                icon: const Icon(LucideIcons.calendar),
                label: Text(b.ed == null ? 'Pilih tanggal kedaluwarsa' : teksEd(b.ed)),
                onPressed: () async {
                  final ed = await pilihKedaluwarsa(ctx, awal: b.ed);
                  if (ed != null) atur(() => b.ed = ed);
                },
              ),
            ],
            const SizedBox(height: 12),
            TextField(
              controller: harga,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(labelText: 'Harga beli per ${b.satuan.nama} (dari faktur, boleh kosong)', prefixText: 'Rp'),
            ),
            const SizedBox(height: 16),
            SizedBox(
              height: UkuranTani.tombolUtamaPda,
              child: FilledButton(
                onPressed: b.produk.punyaKedaluwarsa && b.ed == null ? null : () => Navigator.pop(ctx, true),
                child: Text(b.produk.punyaKedaluwarsa && b.ed == null ? 'Isi tanggal kedaluwarsa dulu' : 'Masukkan ke daftar'),
              ),
            ),
          ]),
        ),
      ),
    );
    b.hargaBeli = FormatTani.bacaRupiah(harga.text);
    return ok ?? false;
  }

  Future<void> _supplier() async {
    final s = await showDialog<Supplier>(context: context, builder: (_) => _DialogSupplier(api: ref.read(apiGudangProvider)));
    if (s != null) setState(() => d.supplier = s);
  }

  Future<void> _simpan() async {
    d.noFaktur = _faktur.text;
    final jumlah = d.baris.length;
    final ya = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Simpan barang masuk?'),
        content: Text('${d.supplier!.nama} · faktur ${d.noFaktur}\n$jumlah jenis barang. Stok gudang pusat langsung bertambah.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Periksa lagi')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Simpan semua')),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    setState(() => _menyimpan = true);
    final p = await coba(context, () => ref.read(apiGudangProvider).simpanPenerimaan(d.keJson(), kunci: d.kunci));
    if (!mounted) return;
    setState(() => _menyimpan = false);
    if (p == null) return; // isian tetap ada; coba lagi memakai kunci yang sama
    BunyiPda.berhasil();
    tampilkanToast(context, '${p.nomor} tersimpan (${p.baris.length} barang).');
    setState(() {
      d.kosongkan();
      _faktur.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    final siap = d.supplier != null && _faktur.text.trim().isNotEmpty && d.baris.isNotEmpty;
    return LayarPda(
      judul: 'Barang masuk',
      aksi: [
        IconButton(
          tooltip: 'Barang masuk hari ini',
          icon: const Icon(LucideIcons.listChecks),
          onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const LayarMasukHariIni())),
        ),
      ],
      isi: Column(children: [
        Padding(
          padding: const EdgeInsets.all(12),
          child: Column(children: [
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(LucideIcons.store),
              title: Text(d.supplier?.nama ?? 'Pilih supplier'),
              trailing: const Icon(LucideIcons.chevronRight),
              onTap: _supplier,
            ),
            TextField(controller: _faktur, decoration: const InputDecoration(labelText: 'No. faktur'), onChanged: (v) => setState(() => d.noFaktur = v)),
            const SizedBox(height: 12),
            KolomScan(kamera: pindaiKamera, onScan: _scan),
          ]),
        ),
        const Divider(height: 1),
        Expanded(
          child: d.baris.isEmpty
              ? const StatusKosong(pesan: 'Belum ada barang. Scan barcode untuk menambah.')
              : ListView.separated(
                  itemCount: d.baris.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (_, i) {
                    final b = d.baris[i];
                    return ListTile(
                      title: Text(b.produk.nama),
                      subtitle: Text([
                        '${Mili.teks(b.mili)} ${b.satuan.nama}',
                        if (b.produk.punyaKedaluwarsa) teksEd(b.ed),
                        b.hargaBeli == null ? 'harga beli kosong' : '${FormatTani.rupiah(b.hargaBeli!)}/${b.satuan.nama}',
                      ].join(' · ')),
                      onTap: () async {
                        await _isian(b);
                        _ubah();
                      },
                      trailing: IconButton(tooltip: 'Hapus', icon: const Icon(LucideIcons.trash2), onPressed: () => setState(() => d.baris.removeAt(i))),
                    );
                  },
                ),
        ),
      ]),
      bawah: TombolBawah(label: 'SIMPAN SEMUA (${d.baris.length})', onPressed: siap ? _simpan : null, memuat: _menyimpan),
    );
  }
}

class _DialogSupplier extends StatefulWidget {
  const _DialogSupplier({required this.api});

  final ApiGudang api;

  @override
  State<_DialogSupplier> createState() => _DialogSupplierState();
}

class _DialogSupplierState extends State<_DialogSupplier> {
  final _cari = TextEditingController();
  late Future<List<Supplier>> _daftar = widget.api.supplier();

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Supplier'),
      content: SizedBox(
        width: 400,
        height: 360,
        child: Column(children: [
          TextField(
            controller: _cari,
            decoration: const InputDecoration(prefixIcon: Icon(LucideIcons.search), hintText: 'Cari nama supplier'),
            onChanged: (v) => setState(() {
              _daftar = widget.api.supplier(cari: v);
            }),
          ),
          Expanded(
            child: FutureBuilder(
              future: _daftar,
              builder: (_, s) => !s.hasData
                  ? const Center(child: CircularProgressIndicator())
                  : ListView(children: [
                      for (final x in s.data!) ListTile(title: Text(x.nama), onTap: () => Navigator.pop(context, x)),
                      if (_cari.text.trim().isNotEmpty)
                        ListTile(
                          leading: const Icon(LucideIcons.plus),
                          title: Text('Tambah "${_cari.text.trim()}"'),
                          onTap: () async {
                            final baru = await coba(context, () => widget.api.tambahSupplier(nama: _cari.text.trim()));
                            if (baru != null && context.mounted) Navigator.pop(context, baru);
                          },
                        ),
                    ]),
            ),
          ),
        ]),
      ),
    );
  }
}

class _DialogDraft extends StatefulWidget {
  const _DialogDraft();

  @override
  State<_DialogDraft> createState() => _DialogDraftState();
}

class _DialogDraftState extends State<_DialogDraft> {
  final _nama = TextEditingController();
  final _satuan = TextEditingController();
  bool _ed = true;

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Produk baru (draft)'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: _nama, autofocus: true, decoration: const InputDecoration(labelText: 'Nama produk')),
          TextField(controller: _satuan, decoration: const InputDecoration(labelText: 'Satuan dasar (mis. botol, sak)')),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: const Text('Punya tanggal kedaluwarsa'), value: _ed, onChanged: (v) => setState(() => _ed = v)),
          const Text('Admin melengkapi harga dan kategori sebelum produk bisa dijual.'),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
          FilledButton(
            onPressed: () {
              if (_nama.text.trim().isEmpty || _satuan.text.trim().isEmpty) return;
              Navigator.pop(context, (_nama.text.trim(), _satuan.text.trim(), _ed));
            },
            child: const Text('Buat'),
          ),
        ],
      );
}

class _DialogHubungkan extends StatefulWidget {
  const _DialogHubungkan({required this.api});

  final ApiGudang api;

  @override
  State<_DialogHubungkan> createState() => _DialogHubungkanState();
}

class _DialogHubungkanState extends State<_DialogHubungkan> {
  Future<List<ProdukGudang>>? _hasil;

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Hubungkan ke produk'),
        content: SizedBox(
          width: 400,
          height: 360,
          child: Column(children: [
            TextField(
              autofocus: true,
              decoration: const InputDecoration(prefixIcon: Icon(LucideIcons.search), hintText: 'Cari nama produk'),
              onSubmitted: (v) => setState(() {
                _hasil = widget.api.cariProduk(v);
              }),
            ),
            Expanded(
              child: FutureBuilder(
                future: _hasil,
                builder: (_, s) => ListView(children: [
                  for (final p in s.data ?? const <ProdukGudang>[])
                    for (final sat in p.satuan.where((x) => x.barcode == null))
                      ListTile(title: Text(p.nama), subtitle: Text('Satuan ${sat.nama} (belum ber-barcode)'), onTap: () => Navigator.pop(context, (p, sat))),
                ]),
              ),
            ),
          ]),
        ),
      );
}

/// Barang masuk hari ini di lokasi ini; batal dengan PIN Owner/Admin (B3).
class LayarMasukHariIni extends ConsumerStatefulWidget {
  const LayarMasukHariIni({super.key});

  @override
  ConsumerState<LayarMasukHariIni> createState() => _LayarMasukHariIniState();
}

class _LayarMasukHariIniState extends ConsumerState<LayarMasukHariIni> {
  late Future<List<Penerimaan>> _daftar = ref.read(apiGudangProvider).daftarPenerimaan();

  Future<void> _batal(Penerimaan p) async {
    final alasan = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Batalkan ${p.nomor}?'),
        content: TextField(controller: alasan, autofocus: true, decoration: const InputDecoration(labelText: 'Alasan (mis. salah jumlah)')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Tutup')),
          FilledButton(onPressed: () => Navigator.pop(ctx, alasan.text.trim().isNotEmpty), child: const Text('Lanjut, minta PIN')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    final pin = await DialogPin.tampil(context, judul: 'PIN Owner/Admin');
    if (pin == null || !mounted) return;
    final api = ref.read(apiGudangProvider);
    final token = await coba(context, () => api.otorisasi(pin: pin, aksi: 'batalkan_penerimaan', subjek: '${p.id}'));
    if (token == null || !mounted) return;
    final hasil = await coba(context, () => api.batalkanPenerimaan(p.id, alasan: alasan.text.trim(), token: token.token));
    if (hasil != null && mounted) {
      tampilkanToast(context, '${p.nomor} dibatalkan. Masukkan ulang yang benar.');
      setState(() {
        _daftar = api.daftarPenerimaan();
      });
    }
  }

  @override
  Widget build(BuildContext context) => LayarPda(
        judul: 'Barang masuk hari ini',
        isi: FutureBuilder(
          future: _daftar,
          builder: (_, s) {
            if (s.hasError) return KotakGalat(s.error.toString());
            if (!s.hasData) return const Center(child: CircularProgressIndicator());
            if (s.data!.isEmpty) return const StatusKosong(pesan: 'Belum ada barang masuk hari ini.');
            return ListView(children: [
              for (final p in s.data!)
                ListTile(
                  title: Text('${p.nomor} · ${p.supplier}'),
                  subtitle: Text('Faktur ${p.noFaktur} · ${p.baris.length} barang'),
                  trailing: p.status == 'batal'
                      ? const BadgeStatus('Batal', jenis: JenisStatus.bahaya)
                      : TextButton(onPressed: () => _batal(p), child: const Text('Batalkan')),
                ),
            ]);
          },
        ),
      );
}
