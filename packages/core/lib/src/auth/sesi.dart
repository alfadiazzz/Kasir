import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/klien_api.dart';
import '../api/penyimpanan_token.dart';
import '../model/model.dart';

/// Jenis aplikasi yang sedang berjalan; menentukan perangkat yang boleh dipakai.
enum JenisAplikasi { kasir, gudang, manajemen }

enum TahapSesi { memuat, belumTerdaftar, perluPin, masuk }

class StatusSesi {
  const StatusSesi({
    required this.tahap,
    this.perangkat,
    this.pengguna,
    this.hak = const {},
    this.galat,
    this.terkunciSampai,
  });

  final TahapSesi tahap;
  final InfoPerangkat? perangkat;
  final Pengguna? pengguna;
  final Set<String> hak;

  /// Pesan untuk ditampilkan di layar saat ini (mis. "PIN salah. Sisa 3 percobaan…").
  final String? galat;

  /// Waktu berakhirnya kunci perangkat sementara (HTTP 429 setelah 5× PIN salah).
  final DateTime? terkunciSampai;

  bool boleh(String h) => hak.contains(h);

  StatusSesi salin({
    TahapSesi? tahap,
    InfoPerangkat? perangkat,
    Pengguna? pengguna,
    Set<String>? hak,
    String? galat,
    DateTime? terkunciSampai,
  }) =>
      StatusSesi(
        tahap: tahap ?? this.tahap,
        perangkat: perangkat ?? this.perangkat,
        pengguna: pengguna ?? this.pengguna,
        hak: hak ?? this.hak,
        galat: galat,
        terkunciSampai: terkunciSampai,
      );
}

/// Diganti (override) oleh tiap aplikasi di ProviderScope.
final jenisAplikasiProvider = Provider<JenisAplikasi>((ref) => throw UnimplementedError('jenisAplikasiProvider wajib di-override'));
final penyimpananTokenProvider = Provider<PenyimpananToken>((ref) => PenyimpananTokenAman());
final versiAplikasiProvider = Provider<String>((ref) => '0.1.0');

final klienApiProvider = Provider<KlienApi>((ref) {
  return KlienApi(alamatServer: '', token: ref.watch(penyimpananTokenProvider), versiAplikasi: ref.watch(versiAplikasiProvider));
});

final sesiProvider = NotifierProvider<PengelolaSesi, StatusSesi>(PengelolaSesi.new);

/// Alur: daftarkan perangkat (sekali) → login PIN → masuk. Token disimpan aman di perangkat.
class PengelolaSesi extends Notifier<StatusSesi> {
  PenyimpananToken get _token => ref.read(penyimpananTokenProvider);
  KlienApi get _api => ref.read(klienApiProvider);

  @override
  StatusSesi build() {
    Future.microtask(muat);
    return const StatusSesi(tahap: TahapSesi.memuat);
  }

  /// Dipanggil saat aplikasi dibuka.
  Future<void> muat() async {
    final alamat = await _token.alamatServer();
    if (alamat == null || await _token.tokenPerangkat() == null) {
      state = const StatusSesi(tahap: TahapSesi.belumTerdaftar);
      return;
    }
    _api.aturAlamat(alamat);
    try {
      if (await _token.tokenPengguna() != null) {
        final r = await _api.get('/auth/saya');
        _terapkanSesi(r);
        return;
      }
    } on GalatApi catch (e) {
      if (!e.tidakBerwenang) {
        state = StatusSesi(tahap: TahapSesi.perluPin, galat: e.pesan);
        return;
      }
      await _token.simpanTokenPengguna(null);
    }
    await _muatPerangkat();
  }

  Future<void> _muatPerangkat() async {
    try {
      final r = await _api.get('/auth/perangkat');
      state = StatusSesi(tahap: TahapSesi.perluPin, perangkat: InfoPerangkat.dariJson(r['perangkat'] as Map<String, dynamic>));
    } on GalatApi catch (e) {
      if (e.tidakBerwenang) {
        // Perangkat dicabut atau token hilang: daftar ulang.
        await _token.simpanTokenPerangkat(null);
        state = StatusSesi(tahap: TahapSesi.belumTerdaftar, galat: e.pesan);
      } else {
        state = StatusSesi(tahap: TahapSesi.perluPin, galat: e.pesan);
      }
    }
  }

  Future<void> daftarPerangkat({required String alamatServer, required String kode, String platform = ''}) async {
    final alamat = alamatServer.trim();
    _api.aturAlamat(alamat);
    try {
      final r = await _api.post('/perangkat/daftar', data: {
        'kode': kode,
        'platform': platform,
        'versi_aplikasi': ref.read(versiAplikasiProvider),
      });
      final perangkat = InfoPerangkat.dariJson(r['perangkat'] as Map<String, dynamic>);
      final jenis = ref.read(jenisAplikasiProvider).name;
      if (perangkat.jenis != jenis) {
        state = StatusSesi(
          tahap: TahapSesi.belumTerdaftar,
          galat: 'Kode ini untuk perangkat ${perangkat.jenis}, bukan aplikasi $jenis. Minta kode yang sesuai ke owner/admin.',
        );
        return;
      }
      await _token.simpanAlamatServer(alamat);
      await _token.simpanTokenPerangkat(r['token_perangkat'] as String);
      state = StatusSesi(tahap: TahapSesi.perluPin, perangkat: perangkat);
    } on GalatApi catch (e) {
      state = StatusSesi(tahap: TahapSesi.belumTerdaftar, galat: e.pesan);
    }
  }

  /// Mengembalikan true kalau berhasil masuk.
  Future<bool> masukPin(String pin) async {
    try {
      await _token.simpanTokenPengguna(null);
      final r = await _api.post('/auth/pin', data: {'pin': pin});
      await _token.simpanTokenPengguna(r['token'] as String);
      _terapkanSesi(r);
      return true;
    } on GalatApi catch (e) {
      DateTime? terkunciSampai;
      if (e.status == 429) {
        final cocok = RegExp(r'(\d+)\s*detik').firstMatch(e.pesan);
        final detik = int.tryParse(cocok?.group(1) ?? '') ?? 60;
        terkunciSampai = DateTime.now().add(Duration(seconds: detik));
      }
      state = state.salin(tahap: TahapSesi.perluPin, galat: e.pesan, terkunciSampai: terkunciSampai);
      return false;
    }
  }

  Future<void> keluar() async {
    try {
      await _api.post('/auth/keluar');
    } on GalatApi {
      // Tetap keluar di perangkat walau server tidak terjangkau.
    }
    await _token.simpanTokenPengguna(null);
    state = StatusSesi(tahap: TahapSesi.perluPin, perangkat: state.perangkat);
  }

  void _terapkanSesi(Map<String, dynamic> r) {
    state = StatusSesi(
      tahap: TahapSesi.masuk,
      perangkat: InfoPerangkat.dariJson(r['perangkat'] as Map<String, dynamic>),
      pengguna: Pengguna.dariJson(r['pengguna'] as Map<String, dynamic>),
      hak: (r['hak'] as List).cast<String>().toSet(),
    );
  }
}
