import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../kas/layar_kas.dart';
import '../transaksi/dialog_pelanggan.dart';
import '../transaksi/state.dart';
import '../umum/otorisasi.dart';

final returHariIniProvider = FutureProvider<List<Retur>>((ref) => ref.watch(apiKasirProvider).daftarRetur());
final returBelumDiprosesProvider = FutureProvider<List<Retur>>((ref) => ref.watch(apiKasirProvider).daftarRetur(query: {'status': 'menunggu,disetujui'}));

/// Jumlah retur yang diketik ("1", "2,5") → format server ("2.5"); null bila tidak sah atau 0.
String? jumlahRetur(String teks) {
  final t = teks.trim().replaceAll(',', '.');
  if (!RegExp(r'^\d+(\.\d{1,3})?$').hasMatch(t)) return null;
  return RegExp(r'^0+(\.0*)?$').hasMatch(t) ? null : t;
}

/// Jumlah (format server, 3 desimal) > maks? Dihitung dalam perseribu, tanpa float. Server tetap memeriksa ulang.
bool melebihiMaks(String jumlah, String maks) {
  int ribuan(String x) {
    final b = x.split('.');
    return int.parse(b[0]) * 1000 + int.parse((b.length > 1 ? b[1] : '').padRight(3, '0').substring(0, 3));
  }
  return ribuan(jumlah) > ribuan(maks);
}

/// Perkiraan nilai (jumlah × harga), dibulatkan ke rupiah; nilai pastinya dari server.
int perkiraanNilai(String jumlah, int harga) {
  final bagian = jumlah.split('.');
  final ribuan = int.parse(bagian[0]) * 1000 + (bagian.length > 1 ? int.parse(bagian[1].padRight(3, '0')) : 0);
  return (ribuan * harga + 500) ~/ 1000;
}

void _segarkan(WidgetRef ref) {
  ref.invalidate(returHariIniProvider);
  ref.invalidate(returBelumDiprosesProvider);
  ref.invalidate(ringkasanKasProvider);
}

void _cetak(BuildContext context, WidgetRef ref, Retur r, {bool ulang = false}) {
  ref.read(layananStrukProvider).cetakRetur(r, ulang: ulang, bukaLaci: !ulang && r.metodeUang == 'tunai' && r.uangKembali > 0).catchError((Object e) {
    if (context.mounted) tampilkanToast(context, 'Retur tersimpan, tetapi struk gagal dicetak: $e', galat: true);
  });
}

/// Menu Retur (prd §7.7, rencana B4). Hanya saat online.
class LayarRetur extends StatelessWidget {
  const LayarRetur({super.key});

  @override
  Widget build(BuildContext context) => const DefaultTabController(
    length: 2,
    child: Column(
      children: [
        TabBar(
          tabs: [
            Tab(text: 'Retur baru'),
            Tab(text: 'Retur hari ini'),
          ],
        ),
        Expanded(child: TabBarView(children: [_TabBaru(), _TabHariIni()])),
      ],
    ),
  );
}

class _TabBaru extends ConsumerStatefulWidget {
  const _TabBaru();

  @override
  ConsumerState<_TabBaru> createState() => _TabBaruState();
}

class _TabBaruState extends ConsumerState<_TabBaru> {
  final _nomor = TextEditingController();
  final _alasan = TextEditingController();
  final _referensi = TextEditingController();
  CariRetur? _c;
  final _jumlah = <int, TextEditingController>{};
  final _kondisi = <int, String>{};
  var _tersegel = false;
  var _transfer = false;
  var _sibuk = false;
  String _kunci = KlienApi.kunciBaru();

  @override
  void dispose() {
    _nomor.dispose();
    _alasan.dispose();
    _referensi.dispose();
    for (final c in _jumlah.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _cari() async {
    final n = _nomor.text.trim();
    if (n.isEmpty) return;
    setState(() => _sibuk = true);
    try {
      final c = await ref.read(apiKasirProvider).cariRetur(n);
      if (!mounted) return;
      for (final x in _jumlah.values) {
        x.dispose();
      }
      setState(() {
        _c = c;
        _jumlah
          ..clear()
          ..addAll({for (final b in c.baris) b.id: TextEditingController()});
        _kondisi
          ..clear()
          ..addAll({for (final b in c.baris) b.id: 'baik'});
        _tersegel = false;
        _transfer = false;
        _alasan.clear();
        _referensi.clear();
        _kunci = KlienApi.kunciBaru();
      });
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  /// Pelanggan terdaftar tanpa struk (B4): pilih pelanggan → pilih transaksinya dari riwayat belanja.
  Future<void> _dariPelanggan() async {
    final api = ref.read(apiKasirProvider);
    final h = await DialogCariPelanggan.tampil(context, api);
    final p = h?.pelanggan;
    if (p == null || !mounted) return;
    try {
      final (_, riwayat) = await api.detailPelanggan(p.id);
      if (!mounted) return;
      final nomor = await showDialog<String>(
        context: context,
        builder: (c) => AlertDialog(
          title: Text('Belanja ${p.nama}'),
          content: SizedBox(
            width: 460,
            child: riwayat.isEmpty
                ? const Text('Belum ada belanja.')
                : ListView(shrinkWrap: true, children: [
                    for (final r in riwayat)
                      if (r['status'] == 'selesai')
                        ListTile(
                          title: Text('${r['nomor']}'),
                          subtitle: Text('${tanggalPendek(DateTime.parse(r['dibuat_pada'] as String))} · ${r['lokasi']} · ${FormatTani.rupiah((r['total'] as num).toInt())}'),
                          onTap: () => Navigator.of(c).pop(r['nomor'] as String),
                        ),
                  ]),
          ),
          actions: [TextButton(onPressed: () => Navigator.of(c).pop(), child: const Text('Batal'))],
        ),
      );
      if (nomor == null || !mounted) return;
      _nomor.text = nomor;
      await _cari();
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  List<Map<String, dynamic>> get _baris => [
    for (final b in _c?.baris ?? const <BarisBisaRetur>[])
      if (jumlahRetur(_jumlah[b.id]!.text) case final j?) {'transaksi_baris_id': b.id, 'jumlah': j, 'kondisi': _kondisi[b.id]},
  ];

  int get _nilai {
    var n = 0;
    for (final b in _c?.baris ?? const <BarisBisaRetur>[]) {
      final j = jumlahRetur(_jumlah[b.id]!.text);
      if (j != null) n += perkiraanNilai(j, b.hargaSatuan);
    }
    return n;
  }

  Future<void> _simpan({bool pakaiPin = false}) async {
    final c = _c;
    if (c == null || _baris.isEmpty || !_tersegel || _sibuk) return;
    final api = ref.read(apiKasirProvider);
    String? token;
    if (pakaiPin) {
      final o = await mintaTokenPin(context, api, aksi: 'izin_retur', keterangan: 'Izinkan retur ${c.nomor}', subjek: c.transaksiId.toString());
      if (o == null) return;
      token = o.token;
    }
    setState(() => _sibuk = true);
    try {
      final r = await api.ajukanRetur({
        'transaksi_id': c.transaksiId,
        'baris': _baris,
        'tersegel': true,
        'metode_uang': _transfer ? 'transfer' : 'tunai',
        if (_transfer && _referensi.text.trim().isNotEmpty) 'referensi': _referensi.text.trim(),
        if (_alasan.text.trim().isNotEmpty) 'alasan': _alasan.text.trim(),
        'token': ?token,
      }, kunci: _kunci);
      _segarkan(ref);
      if (!mounted) return;
      if (r.selesai) {
        _cetak(context, ref, r);
        tampilkanToast(context, 'Retur ${r.nomor} selesai${r.uangKembali > 0 ? ' · Kembalikan ${FormatTani.rupiah(r.uangKembali)}' : ''}');
      } else {
        tampilkanToast(context, 'Retur ${r.nomor} menunggu persetujuan. Proses dari tab Retur hari ini setelah disetujui.');
      }
      setState(() {
        _c = null;
        _nomor.clear();
      });
    } on GalatApi catch (e) {
      if (mounted) tampilkanToast(context, e.pesan, galat: true);
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final online = ref.watch(koneksiProvider).value ?? true;
    final c = _c;
    return Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _nomor,
                  autofocus: true,
                  decoration: const InputDecoration(labelText: 'No. transaksi (scan barcode struk atau ketik)', prefixIcon: Icon(LucideIcons.scanLine)),
                  onSubmitted: (_) => _cari(),
                ),
              ),
              const SizedBox(width: 12),
              FilledButton(onPressed: online && !_sibuk ? _cari : null, child: const Text('Cari')),
          const SizedBox(width: 8),
          OutlinedButton(onPressed: online && !_sibuk ? _dariPelanggan : null, child: const Text('Tanpa struk: cari pelanggan')),
            ],
          ),
          if (!online) const Padding(padding: EdgeInsets.only(top: 8), child: KotakGalat('Retur hanya bisa saat online.')),
          const SizedBox(height: 12),
          if (c == null) const Expanded(child: StatusKosong(pesan: 'Scan struk pembelian untuk memulai retur.')) else Expanded(child: _isi(c, online)),
        ],
      ),
    );
  }

  Widget _isi(CariRetur c, bool online) {
    final perluIzin = c.pengecualian.isNotEmpty;
    final lewatMaks = [
      for (final b in _c?.baris ?? const <BarisBisaRetur>[])
        if (jumlahRetur(_jumlah[b.id]!.text) case final j? when melebihiMaks(j, b.bisaRetur)) b.id,
    ];
    final siap = online && !_sibuk && _tersegel && _baris.isNotEmpty && lewatMaks.isEmpty;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: ListView(
            children: [
              Text('${c.nomor} · ${tanggalPendek(c.dibuatPada)} · ${c.namaLokasi} · ${c.namaPelanggan ?? 'Umum'}', style: const TextStyle(fontWeight: FontWeight.w700)),
              if (c.sisaBonTransaksi > 0)
                Text('Transaksi ini masih punya sisa bon ${FormatTani.rupiah(c.sisaBonTransaksi)}: nilai retur mengurangi bon dulu.', style: const TextStyle(color: WarnaTani.arang600)),
              const SizedBox(height: 8),
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: DataTable(
                  columnSpacing: 20,
                  columns: const [
                    DataColumn(label: Text('Barang')),
                    DataColumn(label: Text('Dibeli'), numeric: true),
                    DataColumn(label: Text('Sudah retur'), numeric: true),
                    DataColumn(label: Text('Retur')),
                    DataColumn(label: Text('Kondisi')),
                  ],
                  rows: [
                    for (final b in c.baris)
                      DataRow(
                        cells: [
                          DataCell(Text('${b.namaProduk} (${b.namaSatuan})')),
                          DataCell(Text(FormatTani.jumlah(b.jumlah))),
                          DataCell(Text(FormatTani.jumlah(b.sudahRetur))),
                          DataCell(
                            SizedBox(
                              width: 90,
                              child: TextField(
                                controller: _jumlah[b.id],
                                enabled: b.bisaRetur != '0.000',
                                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]'))],
                                decoration: InputDecoration(
                                  hintText: 'maks ${FormatTani.jumlah(b.bisaRetur)}',
                                  isDense: true,
                                  errorText: lewatMaks.contains(b.id) ? '' : null, // bingkai merah; pesannya di bawah tabel
                                ),
                                onChanged: (_) => setState(() {}),
                              ),
                            ),
                          ),
                          DataCell(
                            DropdownButton<String>(
                              value: _kondisi[b.id],
                              items: const [
                                DropdownMenuItem(value: 'baik', child: Text('Baik')),
                                DropdownMenuItem(value: 'rusak', child: Text('Rusak')),
                              ],
                              onChanged: (v) => setState(() => _kondisi[b.id] = v ?? 'baik'),
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
              ),
              for (final b in c.baris)
                if (lewatMaks.contains(b.id))
                  Text('${b.namaProduk}: lebih dari maks ${FormatTani.jumlah(b.bisaRetur)}.', style: const TextStyle(color: WarnaTani.bata600)),
            ],
          ),
        ),
        const SizedBox(width: 16),
        SizedBox(
          width: 360,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (perluIzin)
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: WarnaTani.gabah100,
                    borderRadius: BorderRadius.circular(8),
                    border: Border.all(color: WarnaTani.gabah500),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(LucideIcons.triangleAlert, size: 18),
                      const SizedBox(width: 8),
                      Expanded(child: Text('Perlu persetujuan Owner/Admin: ${c.pengecualian.join('; ')}.')),
                    ],
                  ),
                ),
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
                value: _tersegel,
                onChanged: (v) => setState(() => _tersegel = v ?? false),
                title: const Text('Kemasan masih tersegel'),
              ),
              Wrap(
                spacing: 8,
                children: [
                  ChoiceChip(label: const Text('Uang tunai'), selected: !_transfer, onSelected: (_) => setState(() => _transfer = false)),
                  ChoiceChip(label: const Text('Transfer'), selected: _transfer, onSelected: (_) => setState(() => _transfer = true)),
                ],
              ),
              if (_transfer)
                TextField(
                  controller: _referensi,
                  decoration: const InputDecoration(labelText: 'Rekening pelanggan / keterangan'),
                ),
              TextField(
                controller: _alasan,
                decoration: const InputDecoration(labelText: 'Alasan (opsional)'),
              ),
              const SizedBox(height: 12),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Expanded(
                    child: Text('Perkiraan nilai retur', style: TextStyle(color: WarnaTani.arang600)),
                  ),
                  Text(
                    FormatTani.rupiah(_nilai),
                    style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, fontFeatures: TemaTani.angka),
                  ),
                ],
              ),
              const Spacer(),
              if (perluIzin) ...[
                OutlinedButton(onPressed: siap ? () => _simpan(pakaiPin: true) : null, child: const Text('PIN Owner/Admin di sini')),
                const SizedBox(height: 8),
                SizedBox(
                  height: 52,
                  child: FilledButton(onPressed: siap ? _simpan : null, child: const Text('Ajukan persetujuan')),
                ),
              ] else
                SizedBox(
                  height: 52,
                  child: FilledButton(onPressed: siap ? _simpan : null, child: const Text('Simpan retur & cetak struk')),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

class _TabHariIni extends ConsumerWidget {
  const _TabHariIni();

  /// Kunci idempotensi per retur: tetap sama bila koneksi putus lalu ditekan lagi; diganti setelah ada jawaban server.
  static final _kunciProses = <int, String>{};

  Future<void> _proses(BuildContext context, WidgetRef ref, Retur r) async {
    try {
      final baru = await ref.read(apiKasirProvider).prosesRetur(r.id, kunci: _kunciProses.putIfAbsent(r.id, KlienApi.kunciBaru));
      _kunciProses.remove(r.id);
      _segarkan(ref);
      if (!context.mounted) return;
      _cetak(context, ref, baru);
      tampilkanToast(context, 'Retur ${baru.nomor} selesai${baru.uangKembali > 0 ? ' · Kembalikan ${FormatTani.rupiah(baru.uangKembali)}' : ''}');
    } on GalatApi catch (e) {
      if (!e.terputus) _kunciProses.remove(r.id);
      if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  /// Menunggu/disetujui: cukup alasan. Selesai: PIN Owner/Admin (sama dengan void).
  Future<void> _batalkan(BuildContext context, WidgetRef ref, Retur r) async {
    final selesai = r.selesai;
    final alasan = await mintaAlasan(context, lanjut: selesai ? 'Lanjut ke PIN' : 'Batalkan retur');
    if (alasan == null || !context.mounted) return;
    final api = ref.read(apiKasirProvider);
    String? token;
    if (selesai) {
      final o = await mintaTokenPin(context, api, aksi: 'batalkan_retur', keterangan: 'Batalkan ${r.nomor}', subjek: r.id.toString());
      if (o == null) return;
      token = o.token;
    }
    try {
      await api.batalkanRetur(r.id, token: token, alasan: alasan);
      _segarkan(ref);
      if (context.mounted) tampilkanToast(context, '${r.nomor} dibatalkan.');
    } on GalatApi catch (e) {
      if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  Future<void> _cetakUlang(BuildContext context, WidgetRef ref, Retur r) async {
    try {
      final baru = await ref.read(apiKasirProvider).cetakUlangRetur(r.id);
      if (context.mounted) _cetak(context, ref, baru, ulang: true);
    } on GalatApi catch (e) {
      if (context.mounted) tampilkanToast(context, e.pesan, galat: true);
    }
  }

  static const _label = {'menunggu': 'Menunggu', 'disetujui': 'Disetujui', 'ditolak': 'Ditolak', 'selesai': 'Selesai', 'batal': 'Batal'};

  Widget _baris(BuildContext context, WidgetRef ref, Retur r) => ListTile(
    title: Text('${r.nomor} · ${FormatTani.rupiah(r.nilai)}'),
    subtitle: Text('${jamMenit(r.dibuatPada)} · struk ${r.nomorTransaksi} · ${r.namaPelanggan ?? 'Umum'} · ${r.namaKasir}'),
    trailing: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        BadgeStatus(
          _label[r.status] ?? r.status,
          jenis: switch (r.status) {
            'selesai' => JenisStatus.sukses,
            'disetujui' => JenisStatus.aksen,
            'menunggu' => JenisStatus.peringatan,
            _ => JenisStatus.bahaya,
          },
        ),
        const SizedBox(width: 8),
        if (r.status == 'disetujui') FilledButton(onPressed: () => _proses(context, ref, r), child: const Text('Proses')),
        if (r.selesai) OutlinedButton(onPressed: () => _cetakUlang(context, ref, r), child: const Text('Cetak ulang')),
        const SizedBox(width: 8),
        if (const ['menunggu', 'disetujui', 'selesai'].contains(r.status)) OutlinedButton(onPressed: () => _batalkan(context, ref, r), child: const Text('Batalkan')),
      ],
    ),
  );

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final belum = ref.watch(returBelumDiprosesProvider).value ?? const <Retur>[];
    final hari = ref.watch(returHariIniProvider);
    return RefreshIndicator(
      onRefresh: () async => _segarkan(ref),
      child: ListView(
        children: [
          Row(
            children: [
              const Padding(
                padding: EdgeInsets.all(16),
                child: Text(
                  'BELUM DIPROSES',
                  style: TextStyle(fontWeight: FontWeight.w700, color: WarnaTani.arang600),
                ),
              ),
              const Spacer(),
              TextButton.icon(onPressed: () => _segarkan(ref), icon: const Icon(LucideIcons.refreshCw, size: 16), label: const Text('Muat ulang')),
            ],
          ),
          if (belum.isEmpty) const ListTile(title: Text('Tidak ada retur yang menunggu.')),
          for (final r in belum) _baris(context, ref, r),
          const Divider(),
          const Padding(
            padding: EdgeInsets.all(16),
            child: Text(
              'RETUR HARI INI',
              style: TextStyle(fontWeight: FontWeight.w700, color: WarnaTani.arang600),
            ),
          ),
          ...hari.when(
            loading: () => [const Center(child: CircularProgressIndicator())],
            error: (e, _) => [ListTile(title: Text(e is GalatApi ? e.pesan : 'Gagal memuat retur.'))],
            data: (semua) {
              // Yang menunggu/disetujui sudah tampil di "Belum diproses"; jangan diulang di sini.
              final l = semua.where((r) => !belum.any((b) => b.id == r.id)).toList();
              return l.isEmpty ? [const ListTile(title: Text('Belum ada retur hari ini.'))] : [for (final r in l) _baris(context, ref, r)];
            },
          ),
        ],
      ),
    );
  }
}
