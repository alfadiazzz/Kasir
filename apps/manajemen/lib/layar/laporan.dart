import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../simpan_berkas.dart';
import '../umum.dart';

/// Filter satu permintaan laporan. Record supaya kunci provider dibandingkan menurut isinya.
typedef SaringLaporan = ({String jenis, String? dari, String? sampai, int? lokasi, int? kategori, String? tabel, int halaman});

Map<String, Object> _query(SaringLaporan s) => {
      'dari': ?s.dari,
      'sampai': ?s.sampai,
      'lokasi': ?s.lokasi,
      'kategori': ?s.kategori,
      'tabel': ?s.tabel,
      if (s.halaman > 1) 'halaman': s.halaman,
    };

final daftarLaporanProvider = FutureProvider.autoDispose<List<JenisLaporan>>((ref) => ref.watch(apiManajemenProvider).daftarLaporan());
final laporanProvider = FutureProvider.autoDispose.family<Laporan, SaringLaporan>((ref, s) => ref.watch(apiManajemenProvider).laporan(s.jenis, _query(s)));

/// Pilihan lokasi dan kategori untuk filter.
final pilihanSaringProvider = FutureProvider.autoDispose<({List<(int, String)> lokasi, List<(int, String)> kategori})>((ref) async {
  final api = ref.watch(klienApiProvider);
  List<(int, String)> baca(Map<String, dynamic> r) => [for (final x in r['data'] as List) (x['id'] as int, x['nama'] as String)];
  final (l, k) = await (api.get('/lokasi'), api.get('/kategori')).wait;
  return (lokasi: baca(l), kategori: baca(k));
});

enum Periode {
  hariIni('Hari ini'),
  kemarin('Kemarin'),
  tujuhHari('7 hari terakhir'),
  bulanIni('Bulan ini'),
  bulanLalu('Bulan lalu'),
  pilih('Pilih tanggal…');

  const Periode(this.label);
  final String label;

  /// Tanggal awal dan akhir (keduanya ikut). [pilih] tidak punya rentang sendiri.
  (DateTime, DateTime) rentang(DateTime kini) {
    final h = DateTime(kini.year, kini.month, kini.day);
    return switch (this) {
      Periode.kemarin => (DateTime(h.year, h.month, h.day - 1), DateTime(h.year, h.month, h.day - 1)),
      Periode.tujuhHari => (DateTime(h.year, h.month, h.day - 6), h),
      Periode.bulanIni => (DateTime(h.year, h.month), h),
      Periode.bulanLalu => (DateTime(h.year, h.month - 1), DateTime(h.year, h.month, 0)),
      _ => (h, h),
    };
  }
}

/// Tab Laporan (desain §5.4): pilih jenis dan filter, lalu ringkasan, grafik, tabel, Ekspor Excel.
class LayarLaporan extends ConsumerStatefulWidget {
  const LayarLaporan({super.key, this.awal});

  /// Jenis yang langsung dibuka, mis. `hampir-ed` dari Beranda.
  final String? awal;

  @override
  ConsumerState<LayarLaporan> createState() => _LayarLaporanState();
}

class _LayarLaporanState extends ConsumerState<LayarLaporan> {
  late String? _jenis = widget.awal;
  Periode _periode = Periode.bulanIni;
  DateTimeRange? _rentang;
  int? _lokasi;
  int? _kategori;
  bool _mengekspor = false;

  SaringLaporan _saring(JenisLaporan j) {
    final berperiode = j.filter.contains('periode');
    final (dari, sampai) = _rentang == null ? _periode.rentang(DateTime.now()) : (_rentang!.start, _rentang!.end);
    return (
      jenis: j.jenis,
      dari: berperiode ? isoTanggal(dari) : null,
      sampai: berperiode ? isoTanggal(sampai) : null,
      lokasi: j.filter.contains('lokasi') ? _lokasi : null,
      kategori: j.filter.contains('kategori') ? _kategori : null,
      tabel: null,
      halaman: 1,
    );
  }

  Future<void> _aturPeriode(Periode p) async {
    if (p != Periode.pilih) {
      setState(() {
        _periode = p;
        _rentang = null;
      });
      return;
    }
    final r = await showDateRangePicker(context: context, firstDate: DateTime(2026), lastDate: DateTime.now(), initialDateRange: _rentang);
    if (!mounted) return;
    // Batal: bangun ulang supaya pilihan kembali ke periode sebelumnya.
    setState(() {
      if (r == null) return;
      _periode = p;
      _rentang = r;
    });
  }

  Future<void> _ekspor(BuildContext tombol, SaringLaporan s) async {
    // Lembar bagikan di iPad menempel pada tombolnya.
    final kotak = tombol.findRenderObject()! as RenderBox;
    final asal = kotak.localToGlobal(Offset.zero) & kotak.size;
    setState(() => _mengekspor = true);
    final berkas = await jalankan(context, () => ref.read(apiManajemenProvider).eksporLaporan(s.jenis, _query(s)));
    var tersimpan = false;
    try {
      if (berkas != null) tersimpan = await ref.read(simpanBerkasProvider)(berkas.$1, berkas.$2, asal);
    } on Exception {
      if (mounted) tampilkanToast(context, 'Berkas Excel tidak bisa disimpan. Coba lagi.', galat: true);
    }
    if (!mounted) return;
    setState(() => _mengekspor = false);
    if (tersimpan) tampilkanToast(context, 'Laporan disimpan.');
  }

  @override
  Widget build(BuildContext context) {
    final daftar = ref.watch(daftarLaporanProvider);
    return daftar.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (e, _) => StatusKosong(pesan: e is GalatApi ? e.pesan : 'Gagal memuat laporan.', aksi: () => ref.invalidate(daftarLaporanProvider)),
      data: (l) {
        if (l.isEmpty) return const StatusKosong(pesan: 'Tidak ada laporan yang bisa Anda buka.');
        return _isi(l, l.firstWhere((j) => j.jenis == _jenis, orElse: () => l.first));
      },
    );
  }

  Widget _isi(List<JenisLaporan> daftar, JenisLaporan j) {
    final s = _saring(j);
    final d = ref.watch(laporanProvider(s));
    final pilihan = ref.watch(pilihanSaringProvider).value;
    // Di HP dua filter per baris.
    final lebar = MediaQuery.sizeOf(context).width;
    Widget kotak(Widget w) => SizedBox(width: lebar < 500 ? (lebar - 32 - 12) / 2 : 230, child: w);
    return RefreshIndicator(
      onRefresh: () {
        ref.invalidate(laporanProvider);
        return ref.read(laporanProvider(s).future).then((_) {}, onError: (_) {});
      },
      child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.all(16), children: [
        Text('Laporan', style: Theme.of(context).textTheme.headlineSmall),
        const SizedBox(height: 12),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(children: [
            for (final x in daftar)
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(label: Text(x.judul), selected: x.jenis == j.jenis, onSelected: (_) => setState(() => _jenis = x.jenis)),
              ),
          ]),
        ),
        const SizedBox(height: 16),
        Wrap(spacing: 12, runSpacing: 12, crossAxisAlignment: WrapCrossAlignment.center, children: [
          if (j.filter.contains('periode'))
            kotak(_Pilih<Periode>(
              label: 'Periode',
              nilai: _periode,
              isi: [
                for (final p in Periode.values)
                  (p, p == Periode.pilih && _rentang != null ? '${DateFormat('d MMM', 'id').format(_rentang!.start)} – ${DateFormat('d MMM y', 'id').format(_rentang!.end)}' : p.label),
              ],
              ubah: _aturPeriode,
            )),
          if (j.filter.contains('lokasi')) kotak(_Pilih<int?>(label: 'Lokasi', nilai: _lokasi, isi: [(null, 'Semua lokasi'), ...?pilihan?.lokasi], ubah: (v) => setState(() => _lokasi = v))),
          if (j.filter.contains('kategori'))
            kotak(_Pilih<int?>(label: 'Kategori', nilai: _kategori, isi: [(null, 'Semua kategori'), ...?pilihan?.kategori], ubah: (v) => setState(() => _kategori = v))),
          Builder(
            builder: (tombol) => OutlinedButton.icon(
              onPressed: _mengekspor || !d.hasValue ? null : () => _ekspor(tombol, s),
              icon: _mengekspor ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(LucideIcons.fileSpreadsheet),
              label: const Text('Ekspor Excel'),
            ),
          ),
        ]),
        const SizedBox(height: 16),
        ...d.when(
          loading: () => [const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator()))],
          error: (e, _) => [KotakGalat(e is GalatApi ? e.pesan : 'Gagal memuat laporan.', aksi: () => ref.invalidate(laporanProvider(s)), labelAksi: 'Coba lagi')],
          data: (l) => [
            _Ringkasan(l.ringkasan),
            for (final c in l.catatan) Padding(padding: const EdgeInsets.only(top: 12), child: _Catatan(c)),
            for (final g in l.grafik)
              if (g.data.isNotEmpty) _KartuGrafik(g),
            // Kunci menurut filter: tabel kembali ke halaman 1 saat filternya berubah.
            for (final t in l.tabel) _KartuTabel(t, saring: s, key: ValueKey((s, t.kunci))),
          ],
        ),
      ]),
    );
  }
}

class _Pilih<T> extends StatelessWidget {
  const _Pilih({required this.label, required this.nilai, required this.isi, required this.ubah});

  final String label;
  final T nilai;
  final List<(T, String)> isi;
  final ValueChanged<T> ubah;

  @override
  Widget build(BuildContext context) => InputDecorator(
        decoration: InputDecoration(labelText: label, contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4)),
        child: DropdownButtonHideUnderline(
          child: DropdownButton<T>(
            isExpanded: true,
            value: nilai,
            items: [for (final (v, teks) in isi) DropdownMenuItem(value: v, child: Text(teks, overflow: TextOverflow.ellipsis))],
            onChanged: (v) => ubah(v as T),
          ),
        ),
      );
}

class _Ringkasan extends StatelessWidget {
  const _Ringkasan(this.isi);

  final List<(String, String)> isi;

  @override
  Widget build(BuildContext context) => Card(
        margin: EdgeInsets.zero,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Wrap(spacing: 28, runSpacing: 16, children: [
            for (final (i, (label, nilai)) in isi.indexed)
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(label, style: const TextStyle(fontSize: 13, color: WarnaTani.arang600)),
                Text(nilai, style: TemaTani.angkaBesar(ukuran: i == 0 ? 28 : 18, warna: WarnaTani.arang900)),
              ]),
          ]),
        ),
      );
}

class _Catatan extends StatelessWidget {
  const _Catatan(this.teks);

  final String teks;

  @override
  Widget build(BuildContext context) => Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Icon(LucideIcons.info, size: 18, color: WarnaTani.langit600),
        const SizedBox(width: 8),
        Expanded(child: Text(teks)),
      ]);
}

class _KartuGrafik extends StatelessWidget {
  const _KartuGrafik(this.g);

  final GrafikLaporan g;

  @override
  Widget build(BuildContext context) {
    String label(String s) => g.garis ? DateFormat('d MMM', 'id').format(DateTime.parse(s)) : s;
    final data = [for (final (l, n) in g.data) DataGrafik(label(l), n, FormatTani.menurutTipe(g.tipe == 'jumlah' ? '$n' : n, g.tipe))];
    // Tren satu hari bukan garis; satu baris sudah cukup.
    return Card(
      margin: const EdgeInsets.only(top: 16),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          JudulBagian(g.judul),
          const SizedBox(height: 8),
          g.garis && data.length > 1 ? GrafikGaris(data) : GrafikBatang(data),
        ]),
      ),
    );
  }
}

/// Satu tabel, 50 baris per halaman. Halaman berikutnya diminta ke server hanya untuk tabel ini.
class _KartuTabel extends ConsumerStatefulWidget {
  const _KartuTabel(this.awal, {super.key, required this.saring});

  final TabelLaporan awal;
  final SaringLaporan saring;

  @override
  ConsumerState<_KartuTabel> createState() => _KartuTabelState();
}

class _KartuTabelState extends ConsumerState<_KartuTabel> {
  int _halaman = 1;

  @override
  Widget build(BuildContext context) {
    final awal = widget.awal;
    final s = widget.saring;
    final AsyncValue<TabelLaporan> d = _halaman == 1
        ? AsyncData(awal)
        : ref
              .watch(laporanProvider((jenis: s.jenis, dari: s.dari, sampai: s.sampai, lokasi: s.lokasi, kategori: s.kategori, tabel: awal.kunci, halaman: _halaman)))
              .whenData((l) => l.tabel.single);
    final mulai = (_halaman - 1) * awal.perHalaman + 1;
    final akhir = _halaman * awal.perHalaman;
    return Card(
      margin: const EdgeInsets.only(top: 16),
      clipBehavior: Clip.antiAlias,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Padding(padding: const EdgeInsets.fromLTRB(16, 16, 16, 4), child: JudulBagian(awal.judul)),
        if (awal.jumlahBaris == 0)
          const Padding(padding: EdgeInsets.fromLTRB(16, 8, 16, 16), child: Text('Tidak ada data untuk pilihan ini.'))
        else
          d.when(
            loading: () => const Padding(padding: EdgeInsets.all(32), child: Center(child: CircularProgressIndicator())),
            error: (e, _) => Padding(padding: const EdgeInsets.all(16), child: KotakGalat(e is GalatApi ? e.pesan : 'Gagal memuat tabel.')),
            data: _tabel,
          ),
        if (awal.jumlahBaris > awal.perHalaman)
          Row(mainAxisAlignment: MainAxisAlignment.end, children: [
            Text('${FormatTani.ribuan(mulai)}–${FormatTani.ribuan(akhir < awal.jumlahBaris ? akhir : awal.jumlahBaris)} dari ${FormatTani.ribuan(awal.jumlahBaris)}'),
            IconButton(tooltip: 'Halaman sebelumnya', onPressed: _halaman == 1 ? null : () => setState(() => _halaman--), icon: const Icon(LucideIcons.chevronLeft)),
            IconButton(tooltip: 'Halaman berikutnya', onPressed: akhir >= awal.jumlahBaris ? null : () => setState(() => _halaman++), icon: const Icon(LucideIcons.chevronRight)),
          ]),
      ]),
    );
  }

  Widget _tabel(TabelLaporan t) => LayoutBuilder(
        builder: (_, k) => SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: ConstrainedBox(
            constraints: BoxConstraints(minWidth: k.maxWidth),
            child: DataTable(
              columnSpacing: 24,
              horizontalMargin: 16,
              columns: [for (final c in t.kolom) DataColumn(label: Text(c.judul, style: const TextStyle(fontWeight: FontWeight.w700)), numeric: c.angka)],
              rows: [
                for (final b in t.baris)
                  DataRow(cells: [
                    for (final c in t.kolom)
                      DataCell(ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 280),
                        child: Text(
                          FormatTani.menurutTipe(b[c.kunci], c.tipe),
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(fontFeatures: TemaTani.angka, color: b['penting'] == true ? WarnaTani.bata600 : null, fontWeight: b['penting'] == true ? FontWeight.w700 : null),
                        ),
                      )),
                  ]),
              ],
            ),
          ),
        ),
      );
}
