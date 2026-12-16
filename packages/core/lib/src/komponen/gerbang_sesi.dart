import 'dart:io' show Platform;

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../api/versi.dart';
import '../auth/sesi.dart';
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
      return LayarPerluPembaruan(versi: versi, minimum: minimum);
    }
    return switch (sesi.tahap) {
      TahapSesi.memuat => const Scaffold(body: Center(child: LogoTani(ukuran: 56))),
      TahapSesi.belumTerdaftar => LayarDaftarPerangkat(namaAplikasi: namaAplikasi, galat: sesi.galat),
      TahapSesi.perluPin => LayarLoginPin(namaAplikasi: namaAplikasi, sesi: sesi),
      TahapSesi.masuk => isi(context, sesi),
    };
  }
}

/// Layar penghalang saat versi aplikasi di bawah minimum server.
class LayarPerluPembaruan extends StatelessWidget {
  const LayarPerluPembaruan({super.key, required this.versi, required this.minimum});

  final String versi;
  final String minimum;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(32),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              const LogoTani(ukuran: 56),
              const SizedBox(height: 24),
              Text('Aplikasi perlu diperbarui', style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 8),
              Text('Versi Anda $versi, server meminta minimal $minimum. Hubungi Owner/Admin untuk memasang versi terbaru.', textAlign: TextAlign.center),
            ]),
          ),
        ),
      );
}

class _Kartu extends StatelessWidget {
  const _Kartu({required this.anak});

  final List<Widget> anak;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: anak),
                ),
              ),
            ),
          ),
        ),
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
    return _Kartu(anak: [
      const Align(alignment: Alignment.centerLeft, child: LogoTani()),
      const SizedBox(height: 24),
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

  @override
  Widget build(BuildContext context) {
    final t = Theme.of(context).textTheme;
    final lokasi = widget.sesi.perangkat?.lokasi;
    return _Kartu(anak: [
      const Center(child: LogoTani()),
      const SizedBox(height: 16),
      // Nama lokasi jelas supaya tidak salah perangkat (desain.md §4.1).
      Center(
        child: Text(
          lokasi != null ? '📍 ${lokasi.adalahPusat ? lokasi.nama.toUpperCase() : lokasi.nama}' : widget.namaAplikasi,
          style: t.titleLarge,
        ),
      ),
      const SizedBox(height: 4),
      Center(child: Text('Masukkan PIN 6 digit', style: t.bodyMedium?.copyWith(color: WarnaTani.arang600))),
      const SizedBox(height: 24),
      Center(
        child: PapanPin(
          sibuk: _sibuk,
          saatLengkap: (pin) async {
            setState(() => _sibuk = true);
            await ref.read(sesiProvider.notifier).masukPin(pin);
            if (mounted) setState(() => _sibuk = false);
          },
        ),
      ),
      if (widget.sesi.galat != null) ...[const SizedBox(height: 16), KotakGalat(widget.sesi.galat!)],
    ]);
  }
}
