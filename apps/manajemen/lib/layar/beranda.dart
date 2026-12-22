import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

import '../umum.dart';
import 'bon.dart';
import 'detail_cabang.dart';
import 'persetujuan.dart';

/// Kunci = tanggal ISO; null = hari ini menurut server.
final berandaProvider = FutureProvider.autoDispose.family<Beranda, String?>((ref, tanggal) => ref.watch(apiManajemenProvider).beranda(tanggal: tanggal));

/// Beranda owner (desain §5.2): omzet, per cabang, lalu tiga hal yang perlu dilihat.
class LayarBeranda extends ConsumerStatefulWidget {
  const LayarBeranda({super.key, required this.sesi, required this.bukaPersetujuan, required this.bukaLaporan});

  final StatusSesi sesi;
  final VoidCallback bukaPersetujuan;
  final ValueChanged<String> bukaLaporan;

  @override
  ConsumerState<LayarBeranda> createState() => _LayarBerandaState();
}

class _LayarBerandaState extends ConsumerState<LayarBeranda> {
  DateTime? _tanggal;
  late final AppLifecycleListener _siklus;

  String? get _iso => _tanggal == null ? null : isoTanggal(_tanggal!);

  @override
  void initState() {
    super.initState();
    _siklus = AppLifecycleListener(onResume: _segarkan);
  }

  @override
  void dispose() {
    _siklus.dispose();
    super.dispose();
  }

  void _segarkan() {
    ref.invalidate(berandaProvider(_iso));
    ref.invalidate(persetujuanMenungguProvider);
  }

  Future<void> _pilihTanggal() async {
    final kini = DateTime.now();
    final d = await showDatePicker(context: context, initialDate: _tanggal ?? kini, firstDate: DateTime(2026), lastDate: kini);
    if (d != null && mounted) setState(() => _tanggal = isoTanggal(d) == isoTanggal(kini) ? null : d);
  }

  String _salam() {
    final j = DateTime.now().hour;
    return j < 11
        ? 'Selamat pagi'
        : j < 15
        ? 'Selamat siang'
        : j < 18
        ? 'Selamat sore'
        : 'Selamat malam';
  }

  @override
  Widget build(BuildContext context) {
    final t = Theme.of(context).textTheme;
    final kini = DateTime.now();
    final kemarin = DateTime(kini.year, kini.month, kini.day - 1);
    final pilihKemarin = _iso == isoTanggal(kemarin);
    final d = ref.watch(berandaProvider(_iso));
    return RefreshIndicator(
      onRefresh: () {
        _segarkan();
        return ref.read(berandaProvider(_iso).future).then((_) {}, onError: (_) {});
      },
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(20),
        children: [
          Text('${_salam()}, ${widget.sesi.pengguna!.nama}', style: t.headlineSmall),
          Text(DateFormat('EEEE, d MMM y', 'id').format(kini), style: t.bodyMedium?.copyWith(color: WarnaTani.arang600)),
          const SizedBox(height: 16),
          Wrap(spacing: 8, runSpacing: 8, children: [
            ChoiceChip(label: const Text('Hari ini'), selected: _tanggal == null, onSelected: (_) => setState(() => _tanggal = null)),
            ChoiceChip(label: const Text('Kemarin'), selected: pilihKemarin, onSelected: (_) => setState(() => _tanggal = kemarin)),
            ChoiceChip(
              avatar: const Icon(LucideIcons.calendar, size: 16),
              showCheckmark: false,
              label: Text(_tanggal == null || pilihKemarin ? 'Pilih tanggal' : DateFormat('d MMM y', 'id').format(_tanggal!)),
              selected: _tanggal != null && !pilihKemarin,
              onSelected: (_) => _pilihTanggal(),
            ),
          ]),
          const SizedBox(height: 20),
          d.when(
            skipLoadingOnReload: false,
            loading: () => const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator())),
            error: (e, _) => KotakGalat(e is GalatApi ? e.pesan : 'Gagal memuat beranda.', aksi: _segarkan, labelAksi: 'Coba lagi'),
            data: (b) => _isi(b),
          ),
        ],
      ),
    );
  }

  Widget _isi(Beranda b) {
    final tautan = Card(
      child: Column(children: [
        if (widget.sesi.boleh('persetujuan.lihat')) _Tautan(LucideIcons.clipboardCheck, '${b.menunggu} menunggu persetujuan', widget.bukaPersetujuan, penting: b.menunggu > 0),
        if (widget.sesi.boleh('bon.laporan'))
          _Tautan(LucideIcons.receipt, 'Piutang total ${FormatTani.rupiah(b.piutang)}', () => bukaLayar(context, LayarBonManajemen(sesi: widget.sesi))),
        _Tautan(LucideIcons.hourglass, '${b.hampirEd} barang hampir kedaluwarsa', widget.sesi.boleh('laporan.lihat') ? () => widget.bukaLaporan('hampir-ed') : null, penting: b.hampirEd > 0),
      ]),
    );
    final maks = b.cabang.fold(0, (m, c) => c.omzet > m ? c.omzet : m);
    final cabang = Card(
      clipBehavior: Clip.antiAlias,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        const Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: JudulBagian('Per cabang')),
        if (b.cabang.isEmpty) const Padding(padding: EdgeInsets.all(16), child: Text('Belum ada cabang.')),
        for (final c in b.cabang) _BarisCabang(c, maks: maks, ketuk: () => bukaLayar(context, LayarDetailCabang(lokasi: c.lokasiId, nama: c.nama, tanggal: _iso))),
        const SizedBox(height: 8),
      ]),
    );
    final omzet = KartuOmzet(b.ringkasan);
    return LayoutBuilder(
      builder: (_, k) => k.maxWidth >= 760
          ? Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [omzet, const SizedBox(height: 16), tautan])),
              const SizedBox(width: 16),
              Expanded(child: cabang),
            ])
          : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [omzet, const SizedBox(height: 16), cabang, const SizedBox(height: 16), tautan]),
    );
  }
}

/// Omzet besar beserta pembandingnya; dipakai Beranda dan detail cabang.
class KartuOmzet extends StatelessWidget {
  const KartuOmzet(this.r, {super.key});

  final RingkasanOmzet r;

  @override
  Widget build(BuildContext context) {
    final hariIni = r.sampaiJam != null;
    final hari = DateFormat('EEEE', 'id').format(r.tanggal);
    const redup = TextStyle(color: WarnaTani.arang600);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          JudulBagian(hariIni ? 'Omzet hari ini' : 'Omzet ${DateFormat('EEEE, d MMM y', 'id').format(r.tanggal)}'),
          const SizedBox(height: 4),
          FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: Text(FormatTani.rupiah(r.omzet), style: TemaTani.angkaBesar(ukuran: 40, warna: WarnaTani.arang900))),
          const SizedBox(height: 8),
          NaikTurun(r.persenKemarin, hariIni ? 'dari kemarin' : 'dari sehari sebelumnya'),
          NaikTurun(r.persenMingguLalu, hariIni ? 'dari $hari lalu' : 'dari $hari sebelumnya'),
          if (hariIni) Text('Dibandingkan sampai jam yang sama, ${r.sampaiJam}', style: Theme.of(context).textTheme.bodySmall),
          const Divider(height: 24),
          Text('${FormatTani.ribuan(r.transaksi)} transaksi · Bon baru ${FormatTani.rupiah(r.bonBaru)}'),
          Text('Pelunasan bon masuk ${FormatTani.rupiah(r.pelunasan)}', style: redup),
          if (r.retur > 0) Text('Sudah dikurangi retur ${FormatTani.rupiah(r.retur)}', style: redup),
        ]),
      ),
    );
  }
}

/// ▲ 12% dari kemarin. Tanpa pembanding (nol/negatif) tampil "–", bukan persen.
class NaikTurun extends StatelessWidget {
  const NaikTurun(this.persen, this.banding, {super.key});

  final int? persen;
  final String banding;

  @override
  Widget build(BuildContext context) {
    final p = persen;
    final (teks, warna) = switch (p) {
      null => ('–', WarnaTani.arang600),
      0 => ('0%', WarnaTani.arang600),
      > 0 => ('▲ $p%', WarnaTani.daun700),
      _ => ('▼ ${-p}%', WarnaTani.bata600),
    };
    return Text.rich(
      TextSpan(children: [
        TextSpan(text: teks, style: TextStyle(color: warna, fontWeight: FontWeight.w700)),
        if (banding.isNotEmpty) TextSpan(text: ' $banding'),
      ]),
      style: const TextStyle(fontFeatures: TemaTani.angka),
    );
  }
}

class _BarisCabang extends StatelessWidget {
  const _BarisCabang(this.c, {required this.maks, required this.ketuk});

  final OmzetCabang c;
  final int maks;
  final VoidCallback ketuk;

  @override
  Widget build(BuildContext context) => InkWell(
        onTap: ketuk,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(child: Text(namaCabang(c.nama), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
              const SizedBox(width: 8),
              Text(FormatTani.rupiah(c.omzet), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16, fontFeatures: TemaTani.angka)),
            ]),
            const SizedBox(height: 6),
            Batang(nilai: c.omzet, maks: maks),
            const SizedBox(height: 6),
            Row(children: [
              Expanded(child: NaikTurun(c.persenKemarin, 'dari kemarin')),
              const SizedBox(width: 8),
              switch (c.statusKas) {
                'tutup' when c.selisihBesar => BadgeStatus('Selisih ${FormatTani.rupiah(c.selisihKas ?? 0)}', jenis: JenisStatus.bahaya),
                'tutup' => const BadgeStatus('Kas tutup'),
                'belum_tutup' => const BadgeStatus('Belum tutup', jenis: JenisStatus.peringatan),
                _ => const BadgeStatus('Belum buka', jenis: JenisStatus.info),
              },
            ]),
          ]),
        ),
      );
}

class _Tautan extends StatelessWidget {
  const _Tautan(this.ikon, this.teks, this.ketuk, {this.penting = false});

  final IconData ikon;
  final String teks;
  final VoidCallback? ketuk;
  final bool penting;

  @override
  Widget build(BuildContext context) => ListTile(
        leading: Icon(ikon, color: penting ? WarnaTani.bata600 : WarnaTani.tanah600),
        title: Text(teks),
        trailing: ketuk == null ? null : const Icon(LucideIcons.chevronRight),
        onTap: ketuk,
      );
}
