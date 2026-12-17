import 'dart:async';
import 'dart:io' show Platform;

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/koneksi.dart';
import '../api/versi.dart';
import '../auth/sesi.dart';
import '../tema/tema.dart';
import '../tema/warna.dart';
import 'komponen.dart';
import 'papan_pin.dart';

/// Menampilkan layar sesuai tahap sesi: daftar perangkat → PIN → aplikasi.
class GerbangSesi extends ConsumerWidget {
  const GerbangSesi({super.key, required this.namaAplikasi, required this.isi});

  final String namaAplikasi;

  /// Layar aplikasi setelah masuk.
  final Widget Function(BuildContext context, StatusSesi sesi) isi;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sesi = ref.watch(sesiProvider);
    final minimum = ref.watch(versiMinimumProvider).value;
    final versi = ref.watch(versiAplikasiProvider);
    // Aplikasi di bawah versi minimum tidak boleh dipakai (prd.md §8); perangkat yang belum terdaftar belum punya server.
    if (minimum != null && sesi.tahap != TahapSesi.memuat && sesi.tahap != TahapSesi.belumTerdaftar && versiDiBawah(versi, minimum)) {
      return LayarPerluPembaruan(versi: versi, minimum: minimum, namaAplikasi: namaAplikasi);
    }
    return switch (sesi.tahap) {
      TahapSesi.memuat => const Scaffold(body: Center(child: LogoTani(ukuran: 56))),
      TahapSesi.belumTerdaftar => LayarDaftarPerangkat(namaAplikasi: namaAplikasi, galat: sesi.galat),
      TahapSesi.perluPin => LayarLoginPin(namaAplikasi: namaAplikasi, sesi: sesi),
      TahapSesi.masuk => isi(context, sesi),
    };
  }
}

/// Bilah kepala hijau daun-800 untuk layar masuk & pendaftaran perangkat (Figma 08).
class _BilahKepalaAuth extends ConsumerWidget {
  const _BilahKepalaAuth({required this.namaAplikasi});

  final String namaAplikasi;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final online = ref.watch(koneksiProvider).value ?? true;
    return Container(
      height: 64,
      color: WarnaTani.daun800,
      padding: const EdgeInsets.symmetric(horizontal: 20),
      child: Row(children: [
        LogoTani(
          ukuran: 36,
          warnaTeks: WarnaTani.putih,
          subjudul: namaAplikasi,
          warnaSubjudul: WarnaTani.daun100,
        ),
        const Spacer(),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
          decoration: BoxDecoration(
            color: online ? WarnaTani.daun700 : WarnaTani.bata600,
            borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
          ),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(online ? LucideIcons.wifi : LucideIcons.wifiOff, size: 14, color: WarnaTani.putih),
            const SizedBox(width: 6),
            Text(
              online ? 'Tersambung' : 'Terputus',
              style: const TextStyle(color: WarnaTani.putih, fontSize: 12, fontWeight: FontWeight.w600),
            ),
          ]),
        ),
      ]),
    );
  }
}

/// Layar penghalang saat versi aplikasi di bawah minimum server.
class LayarPerluPembaruan extends StatelessWidget {
  const LayarPerluPembaruan({super.key, required this.versi, required this.minimum, this.namaAplikasi = 'Tani 99'});

  final String versi;
  final String minimum;
  final String namaAplikasi;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Column(children: [
          _BilahKepalaAuth(namaAplikasi: namaAplikasi),
          Expanded(
            child: Center(
              child: Padding(
                padding: const EdgeInsets.all(32),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 440),
                  child: Card(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                        const BadgeStatus('Pembaruan Wajib', jenis: JenisStatus.peringatan),
                        const SizedBox(height: 16),
                        Text('Aplikasi perlu diperbarui', style: Theme.of(context).textTheme.headlineSmall, textAlign: TextAlign.center),
                        const SizedBox(height: 8),
                        Text(
                          'Versi Anda $versi, server meminta minimal $minimum. Hubungi Owner/Admin untuk memasang versi terbaru.',
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: WarnaTani.arang600),
                        ),
                      ]),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ]),
      );
}

class _Kartu extends StatelessWidget {
  const _Kartu({required this.namaAplikasi, required this.anak});

  final String namaAplikasi;
  final List<Widget> anak;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Column(children: [
          _BilahKepalaAuth(namaAplikasi: namaAplikasi),
          Expanded(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(24),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 440),
                  child: Card(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: anak),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ]),
      );
}

/// Pendaftaran sekali per perangkat: alamat server + kode dari owner/admin (prd.md §7.1).
class LayarDaftarPerangkat extends ConsumerStatefulWidget {
  const LayarDaftarPerangkat({super.key, required this.namaAplikasi, this.galat});

  final String namaAplikasi;
  final String? galat;

  @override
  ConsumerState<LayarDaftarPerangkat> createState() => _LayarDaftarPerangkatState();
}

class _LayarDaftarPerangkatState extends ConsumerState<LayarDaftarPerangkat> {
  final _alamat = TextEditingController(text: 'https://');
  final _kode = TextEditingController();
  bool _sibuk = false;

  @override
  void dispose() {
    _alamat.dispose();
    _kode.dispose();
    super.dispose();
  }

  Future<void> _kirim() async {
    if (_kode.text.trim().isEmpty || _alamat.text.trim().length < 10) return;
    setState(() => _sibuk = true);
    await ref.read(sesiProvider.notifier).daftarPerangkat(
          alamatServer: _alamat.text,
          kode: _kode.text,
          platform: kIsWeb ? 'web' : Platform.operatingSystem,
        );
    if (mounted) setState(() => _sibuk = false);
  }

  @override
  Widget build(BuildContext context) {
    final t = Theme.of(context).textTheme;
    return _Kartu(namaAplikasi: widget.namaAplikasi, anak: [
      const Align(alignment: Alignment.centerLeft, child: BadgeStatus('Setup Awal · Sekali per Perangkat', jenis: JenisStatus.peringatan)),
      const SizedBox(height: 16),
      Text('Daftarkan perangkat ini', style: t.headlineSmall),
      const SizedBox(height: 8),
      Text('Minta kode pendaftaran ke owner atau admin pusat. Cukup sekali untuk perangkat ini (${widget.namaAplikasi}).',
          style: t.bodyMedium?.copyWith(color: WarnaTani.arang600)),
      const SizedBox(height: 24),
      TextField(
        key: const Key('alamat-server'),
        controller: _alamat,
        keyboardType: TextInputType.url,
        decoration: const InputDecoration(labelText: 'Alamat server'),
      ),
      const SizedBox(height: 16),
      TextField(
        key: const Key('kode-daftar'),
        controller: _kode,
        textCapitalization: TextCapitalization.characters,
        style: const TextStyle(fontSize: 24, letterSpacing: 4, fontWeight: FontWeight.w700),
        decoration: const InputDecoration(labelText: 'Kode pendaftaran (8 karakter)'),
        onSubmitted: (_) => _kirim(),
      ),
      if (widget.galat != null) ...[const SizedBox(height: 16), KotakGalat(widget.galat!)],
      const SizedBox(height: 24),
      FilledButton(onPressed: _sibuk ? null : _kirim, child: Text(_sibuk ? 'Mendaftarkan…' : 'Daftarkan')),
    ]);
  }
}

class LayarLoginPin extends ConsumerStatefulWidget {
  const LayarLoginPin({super.key, required this.namaAplikasi, required this.sesi});

  final String namaAplikasi;
  final StatusSesi sesi;

  @override
  ConsumerState<LayarLoginPin> createState() => _LayarLoginPinState();
}

class _LayarLoginPinState extends ConsumerState<LayarLoginPin> {
  bool _sibuk = false;
  Timer? _timerKunci;
  int _sisaDetik = 0;

  @override
  void initState() {
    super.initState();
    _sinkronKunci();
  }

  @override
  void didUpdateWidget(covariant LayarLoginPin oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.sesi.terkunciSampai != widget.sesi.terkunciSampai) {
      _sinkronKunci();
    }
  }

  @override
  void dispose() {
    _timerKunci?.cancel();
    super.dispose();
  }

  void _sinkronKunci() {
    _timerKunci?.cancel();
    final sampai = widget.sesi.terkunciSampai;
    if (sampai == null) {
      _sisaDetik = 0;
      return;
    }
    final sisa = sampai.difference(DateTime.now()).inSeconds;
    if (sisa <= 0) {
      _sisaDetik = 0;
      return;
    }
    _sisaDetik = sisa;
    _timerKunci = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) {
        t.cancel();
        return;
      }
      final hitung = sampai.difference(DateTime.now()).inSeconds;
      if (hitung <= 0) {
        t.cancel();
        setState(() => _sisaDetik = 0);
      } else {
        setState(() => _sisaDetik = hitung);
      }
    });
  }

  String _formatMenitDetik(int detik) {
    final m = (detik ~/ 60).toString().padLeft(2, '0');
    final s = (detik % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    final t = Theme.of(context).textTheme;
    final lokasi = widget.sesi.perangkat?.lokasi;
    final terkunci = _sisaDetik > 0;
    return _Kartu(namaAplikasi: widget.namaAplikasi, anak: [
      // Nama lokasi jelas supaya tidak salah perangkat (desain.md §4.1 & Figma 08).
      Center(
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
          decoration: BoxDecoration(
            color: WarnaTani.daun100,
            borderRadius: BorderRadius.circular(20),
          ),
          child: Text(
            lokasi != null ? '📍 ${lokasi.adalahPusat ? lokasi.nama.toUpperCase() : lokasi.nama}' : widget.namaAplikasi,
            style: t.titleMedium?.copyWith(color: WarnaTani.daun800, fontWeight: FontWeight.w700),
          ),
        ),
      ),
      const SizedBox(height: 12),
      if (terkunci) ...[
        Container(
          key: const Key('kartu-kunci-pin'),
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: WarnaTani.bata100,
            borderRadius: BorderRadius.circular(UkuranTani.radiusKartu),
            border: Border.all(color: WarnaTani.bata600, width: 1.5),
          ),
          child: Column(children: [
            const Icon(LucideIcons.lock, color: WarnaTani.bata600, size: 28),
            const SizedBox(height: 8),
            Text('Perangkat Terkunci Sementara', style: t.titleMedium?.copyWith(color: WarnaTani.bata600, fontWeight: FontWeight.w700), textAlign: TextAlign.center),
            const SizedBox(height: 6),
            Text(
              _formatMenitDetik(_sisaDetik),
              style: const TextStyle(fontSize: 38, fontWeight: FontWeight.w700, color: WarnaTani.bata600, fontFeatures: TemaTani.angka),
            ),
            if (widget.sesi.galat != null) ...[
              const SizedBox(height: 6),
              Text(widget.sesi.galat!, textAlign: TextAlign.center, style: const TextStyle(color: WarnaTani.bata600, fontSize: 13)),
            ],
          ]),
        ),
        const SizedBox(height: 12),
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: WarnaTani.krem50,
            borderRadius: BorderRadius.circular(UkuranTani.radiusInput),
            border: Border.all(color: WarnaTani.arang300),
          ),
          child: const Text(
            'Lupa PIN? Hubungi Owner untuk mereset PIN dari aplikasi Tani 99 Manajemen.',
            textAlign: TextAlign.center,
            style: TextStyle(color: WarnaTani.arang600, fontSize: 13),
          ),
        ),
        const SizedBox(height: 16),
      ] else ...[
        Center(child: Text('Masukkan PIN 6 digit', style: t.titleLarge)),
        const SizedBox(height: 4),
        Center(child: Text('Ketik di keyboard atau tekan angka di layar', style: t.bodySmall?.copyWith(color: WarnaTani.arang600))),
        const SizedBox(height: 20),
      ],
      Center(
        child: PapanPin(
          sibuk: _sibuk || terkunci,
          saatLengkap: (pin) async {
            setState(() => _sibuk = true);
            await ref.read(sesiProvider.notifier).masukPin(pin);
            if (mounted) setState(() => _sibuk = false);
          },
        ),
      ),
      if (!terkunci && widget.sesi.galat != null) ...[const SizedBox(height: 16), KotakGalat(widget.sesi.galat!)],
    ]);
  }
}
