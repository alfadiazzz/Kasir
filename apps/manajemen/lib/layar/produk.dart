import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';

/// Daftar produk dengan pencarian (nama, kode, merek, barcode).
class LayarProduk extends ConsumerStatefulWidget {
  const LayarProduk({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarProduk> createState() => _LayarProdukState();
}

class _LayarProdukState extends ConsumerState<LayarProduk> {
  final _cari = TextEditingController();
  var _draft = false;
  late var _muat = _ambil();

  Future<List<Map<String, dynamic>>> _ambil() =>
      ambilDaftar(ref, '/produk', query: {'per_halaman': 100, if (_cari.text.trim().isNotEmpty) 'cari': _cari.text.trim(), if (_draft) 'status': 'draft'});

  void _ulang() => setState(() {
    _muat = _ambil();
  });

  Future<void> _buka(int? id) async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => LayarDetailProduk(sesi: widget.sesi, id: id),
      ),
    );
    _ulang();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Produk & harga')),
      floatingActionButton: widget.sesi.boleh('katalog.kelola')
          ? FloatingActionButton.extended(onPressed: () => _buka(null), icon: const Icon(Icons.add), label: const Text('Produk baru'))
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
            child: TextField(
              controller: _cari,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _ulang(),
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: 'Cari nama, kode, merek, atau barcode',
                suffixIcon: IconButton(
                  icon: const Icon(Icons.clear),
                  onPressed: () {
                    _cari.clear();
                    _ulang();
                  },
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Align(
              alignment: Alignment.centerLeft,
              child: FilterChip(
                label: const Text('Draft dari gudang (perlu dilengkapi)'),
                selected: _draft,
                onSelected: (v) {
                  _draft = v;
                  _ulang();
                },
              ),
            ),
          ),
          Expanded(
            child: DaftarServer(
              muat: _muat,
              kosong: _draft ? 'Tidak ada produk draft.' : 'Produk tidak ditemukan.',
              item: (p) {
                final satuan = (p['satuan'] as List).cast<Map<String, dynamic>>();
                final dasar = satuan.where((s) => s['adalah_dasar'] == true).firstOrNull;
                final harga = dasar?['harga_eceran'] as int?;
                return ListTile(
                  title: Text(p['nama'] as String),
                  subtitle: Text([p['kode'], if (p['merek'] != null) p['merek'], if (p['kategori'] != null) (p['kategori'] as Map)['nama']].join(' · ')),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (p['status'] == 'draft') const BadgeStatus('Draft', jenis: JenisStatus.peringatan),
                      if (p['status'] == 'nonaktif') const BadgeStatus('Nonaktif', jenis: JenisStatus.bahaya),
                      const SizedBox(width: 8),
                      Text(harga == null ? 'Belum ada harga' : '${FormatTani.rupiah(harga)}/${dasar!['nama']}'),
                    ],
                  ),
                  onTap: () => _buka(p['id'] as int),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

/// Detail / formulir produk. [id] null = produk baru.
class LayarDetailProduk extends ConsumerStatefulWidget {
  const LayarDetailProduk({super.key, required this.sesi, this.id});

  final StatusSesi sesi;
  final int? id;

  @override
  ConsumerState<LayarDetailProduk> createState() => _LayarDetailProdukState();
}

class _LayarDetailProdukState extends ConsumerState<LayarDetailProduk> {
  final _form = GlobalKey<FormState>();
  final _nama = TextEditingController();
  final _merek = TextEditingController();
  final _bahan = TextEditingController();
  final _kode = TextEditingController();
  // Satuan dasar untuk produk baru.
  final _satuanDasar = TextEditingController(text: 'botol');
  final _barcode = TextEditingController();
  final _hargaEceran = TextEditingController();
  int? _kategori;
  var _curah = false;
  var _ed = true;
  var _status = 'aktif';
  Map<String, dynamic>? _produk;
  List<Map<String, dynamic>> _kategoriList = [];
  String? _galat;
  var _memuat = true;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    final api = ref.read(klienApiProvider);
    try {
      _kategoriList = await ambilDaftar(ref, '/kategori');
      if (widget.id != null) {
        final p = ((await api.get('/produk/${widget.id}'))['data'] as Map).cast<String, dynamic>();
        _isi(p);
      }
    } on GalatApi catch (e) {
      _galat = e.pesan;
    }
    if (mounted) setState(() => _memuat = false);
  }

  void _isi(Map<String, dynamic> p) {
    _produk = p;
    _nama.text = p['nama'] as String;
    _merek.text = (p['merek'] as String?) ?? '';
    _bahan.text = (p['bahan_aktif'] as String?) ?? '';
    _kode.text = (p['kode'] as String?) ?? '';
    _kategori = p['kategori_id'] as int?;
    _curah = p['dijual_curah'] as bool;
    _ed = p['punya_kedaluwarsa'] as bool;
    _status = p['status'] as String;
  }

  Future<void> _simpan() async {
    if (!_form.currentState!.validate()) return;
    final api = ref.read(klienApiProvider);
    final data = <String, dynamic>{
      'nama': _nama.text.trim(),
      'merek': _merek.text.trim().isEmpty ? null : _merek.text.trim(),
      'bahan_aktif': _bahan.text.trim().isEmpty ? null : _bahan.text.trim(),
      'kategori_id': _kategori,
      'dijual_curah': _curah,
      'punya_kedaluwarsa': _ed,
      'status': _status,
      if (_kode.text.trim().isNotEmpty) 'kode': _kode.text.trim(),
    };
    if (_produk == null) {
      data['satuan'] = [
        {
          'nama': _satuanDasar.text.trim(),
          'faktor': 1,
          'adalah_dasar': true,
          'barcode': _barcode.text.trim().isEmpty ? null : _barcode.text.trim(),
          'harga_eceran': FormatTani.bacaRupiah(_hargaEceran.text),
        },
      ];
    }
    final r = await jalankan(
      context,
      () => _produk == null ? api.post('/produk', data: data) : api.patch('/produk/${_produk!['id']}', data: data),
      sukses: 'Produk disimpan.',
    );
    if (r == null || !mounted) return;
    final baru = _produk == null;
    setState(() => _isi((r['data'] as Map).cast<String, dynamic>()));
    if (baru) _segarkan();
  }

  Future<void> _segarkan() async {
    final r = await jalankan(context, () => ref.read(klienApiProvider).get('/produk/${_produk!['id']}'));
    if (r != null && mounted) setState(() => _isi((r['data'] as Map).cast<String, dynamic>()));
  }

  Future<void> _formSatuan([Map<String, dynamic>? s]) async {
    final api = ref.read(klienApiProvider);
    final nama = TextEditingController(text: s?['nama'] as String?);
    final faktor = TextEditingController(text: s == null ? '' : FormatTani.jumlah('${s['faktor']}'));
    final barcode = TextEditingController(text: s?['barcode'] as String?);
    final dasar = _dasar?['nama'] ?? 'satuan dasar';
    await dialogFormulir(
      context,
      judul: s == null ? 'Tambah satuan' : 'Ubah satuan ${s['nama']}',
      isi: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(
            controller: nama,
            decoration: const InputDecoration(labelText: 'Nama satuan, mis. dus'),
          ),
          const SizedBox(height: 12),
          if (s?['adalah_dasar'] != true)
            TextField(
              controller: faktor,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: 'Isi (dalam $dasar)', helperText: 'Mis. 1 dus = 40 $dasar → isi 40'),
            ),
          const SizedBox(height: 12),
          TextField(
            controller: barcode,
            decoration: const InputDecoration(labelText: 'Barcode (boleh kosong)'),
          ),
        ],
      ),
      simpan: () async {
        final f = FormatTani.bacaJumlah(faktor.text);
        final data = {
          'nama': nama.text.trim(),
          if (s?['adalah_dasar'] != true) 'faktor': f,
          'barcode': barcode.text.trim().isEmpty ? null : barcode.text.trim(),
        };
        if (s == null) data['faktor'] = f;
        final r = await jalankan(
          context,
          () => s == null ? api.post('/produk/${_produk!['id']}/satuan', data: data) : api.patch('/satuan/${s['id']}', data: data),
          sukses: 'Satuan disimpan.',
        );
        if (r != null) _segarkan();
        return r != null;
      },
    );
  }

  Future<void> _formHarga(Map<String, dynamic> s) async {
    final api = ref.read(klienApiProvider);
    String awal(Object? v) => v == null ? '' : FormatTani.ribuan(v as int);
    final e = TextEditingController(text: awal(s['harga_eceran']));
    final l = TextEditingController(text: awal(s['harga_langganan']));
    final g = TextEditingController(text: awal(s['harga_grosir']));
    Widget kolom(TextEditingController c, String label) => Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextField(
        controller: c,
        keyboardType: TextInputType.number,
        decoration: InputDecoration(labelText: label, prefixText: 'Rp '),
      ),
    );
    await dialogFormulir(
      context,
      judul: 'Harga per ${s['nama']}',
      isi: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          kolom(e, 'Eceran (wajib agar bisa dijual)'),
          kolom(l, 'Langganan (kosong = pakai eceran)'),
          kolom(g, 'Grosir (kosong = pakai eceran)'),
          Text('Harga ini berlaku di semua cabang, kecuali cabang yang punya harga khusus yang sudah disetujui.', style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
      simpan: () async {
        final r = await jalankan(
          context,
          () => api.put(
            '/satuan/${s['id']}/harga',
            data: {
              'harga_eceran': FormatTani.bacaRupiah(e.text),
              'harga_langganan': FormatTani.bacaRupiah(l.text),
              'harga_grosir': FormatTani.bacaRupiah(g.text),
            },
          ),
          sukses: 'Harga disimpan.',
        );
        if (r != null) _segarkan();
        return r != null;
      },
    );
  }

  Future<void> _hapusSatuan(Map<String, dynamic> s) async {
    if (!await konfirmasi(context, 'Hapus satuan ${s['nama']}?', ya: 'Hapus', bahaya: true)) return;
    if (!mounted) return;
    final r = await jalankan(context, () => ref.read(klienApiProvider).delete('/satuan/${s['id']}'), sukses: 'Satuan dihapus.');
    if (r != null) _segarkan();
  }

  Map<String, dynamic>? get _dasar => ((_produk?['satuan'] as List?) ?? []).cast<Map<String, dynamic>>().where((s) => s['adalah_dasar'] == true).firstOrNull;

  @override
  Widget build(BuildContext context) {
    final kelola = widget.sesi.boleh('katalog.kelola');
    final kelolaHarga = widget.sesi.boleh('harga.kelola');
    if (_memuat) return const Scaffold(body: Center(child: CircularProgressIndicator()));
    if (_galat != null) {
      return Scaffold(appBar: AppBar(), body: StatusKosong(pesan: _galat!));
    }
    final satuan = ((_produk?['satuan'] as List?) ?? []).cast<Map<String, dynamic>>();
    final teks = Theme.of(context).textTheme;
    return Scaffold(
      appBar: AppBar(title: Text(_produk == null ? 'Produk baru' : _produk!['nama'] as String)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 720),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (_produk != null) Text('Kode ${_produk!['kode']} · kode internal ${_produk!['kode_internal']}', style: teks.bodySmall),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _nama,
                      enabled: kelola,
                      validator: wajib,
                      decoration: const InputDecoration(labelText: 'Nama produk'),
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: TextFormField(
                            controller: _merek,
                            enabled: kelola,
                            decoration: const InputDecoration(labelText: 'Merek'),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: DropdownButtonFormField<int>(
                            initialValue: _kategori,
                            validator: (v) => v == null ? 'Pilih kategori' : null,
                            decoration: const InputDecoration(labelText: 'Kategori'),
                            items: [for (final k in _kategoriList) DropdownMenuItem(value: k['id'] as int, child: Text(k['nama'] as String))],
                            onChanged: kelola ? (v) => setState(() => _kategori = v) : null,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _bahan,
                      enabled: kelola,
                      decoration: const InputDecoration(labelText: 'Bahan aktif'),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _kode,
                      enabled: kelola,
                      decoration: const InputDecoration(labelText: 'Kode produk (kosong = dibuat otomatis)'),
                    ),
                    SwitchListTile(value: _ed, onChanged: kelola ? (v) => setState(() => _ed = v) : null, title: const Text('Punya tanggal kedaluwarsa')),
                    SwitchListTile(
                      value: _curah,
                      onChanged: kelola ? (v) => setState(() => _curah = v) : null,
                      title: const Text('Bisa dijual curah (jumlah desimal)'),
                    ),
                    if (_produk != null)
                      DropdownButtonFormField<String>(
                        initialValue: _status,
                        decoration: const InputDecoration(labelText: 'Status'),
                        items: const [
                          DropdownMenuItem(value: 'draft', child: Text('Draft (belum dijual)')),
                          DropdownMenuItem(value: 'aktif', child: Text('Aktif')),
                          DropdownMenuItem(value: 'nonaktif', child: Text('Nonaktif')),
                        ],
                        onChanged: kelola ? (v) => setState(() => _status = v!) : null,
                      ),
                    if (_produk == null) ...[
                      const SizedBox(height: 16),
                      Text('Satuan dasar', style: teks.titleMedium),
                      const SizedBox(height: 4),
                      Text('Stok disimpan dalam satuan ini. Satuan lain (dus, karton) bisa ditambah setelah produk disimpan.', style: teks.bodySmall),
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Expanded(
                            child: TextFormField(
                              controller: _satuanDasar,
                              validator: wajib,
                              decoration: const InputDecoration(labelText: 'Nama satuan, mis. botol'),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: TextFormField(
                              controller: _barcode,
                              decoration: const InputDecoration(labelText: 'Barcode'),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: TextFormField(
                              controller: _hargaEceran,
                              keyboardType: TextInputType.number,
                              decoration: const InputDecoration(labelText: 'Harga eceran', prefixText: 'Rp '),
                            ),
                          ),
                        ],
                      ),
                    ],
                    const SizedBox(height: 16),
                    if (kelola) FilledButton(onPressed: _simpan, child: const Text('Simpan produk')),
                    if (_produk != null) ...[
                      const SizedBox(height: 24),
                      Row(
                        children: [
                          Expanded(child: Text('Satuan & harga', style: teks.titleMedium)),
                          if (kelola) TextButton.icon(onPressed: _formSatuan, icon: const Icon(Icons.add), label: const Text('Tambah satuan')),
                        ],
                      ),
                      for (final s in satuan)
                        Card(
                          child: ListTile(
                            title: Row(
                              children: [
                                Text(s['nama'] as String),
                                const SizedBox(width: 8),
                                if (s['adalah_dasar'] == true) const BadgeStatus('Dasar', jenis: JenisStatus.info),
                                if (s['bisa_dijual'] != true) ...[
                                  const SizedBox(width: 8),
                                  const BadgeStatus('Belum bisa dijual', jenis: JenisStatus.peringatan),
                                ],
                              ],
                            ),
                            subtitle: Text(
                              [
                                if (s['adalah_dasar'] != true) 'isi ${FormatTani.jumlah('${s['faktor']}')} ${_dasar?['nama'] ?? ''}',
                                if (s['barcode'] != null) 'barcode ${s['barcode']}',
                                'E ${_rp(s['harga_eceran'])} · L ${_rp(s['harga_langganan'])} · G ${_rp(s['harga_grosir'])}',
                              ].join(' · '),
                            ),
                            trailing: PopupMenuButton<String>(
                              onSelected: (a) => switch (a) {
                                'harga' => _formHarga(s),
                                'ubah' => _formSatuan(s),
                                _ => _hapusSatuan(s),
                              },
                              itemBuilder: (_) => [
                                if (kelolaHarga) const PopupMenuItem(value: 'harga', child: Text('Atur harga')),
                                if (kelola) const PopupMenuItem(value: 'ubah', child: Text('Ubah satuan')),
                                if (kelola && s['adalah_dasar'] != true) const PopupMenuItem(value: 'hapus', child: Text('Hapus satuan')),
                              ],
                            ),
                          ),
                        ),
                    ],
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  static String _rp(Object? v) => v == null ? '–' : FormatTani.rupiah(v as int);
}
