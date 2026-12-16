import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Tempat menyimpan token perangkat dan token pengguna.
abstract class PenyimpananToken {
  Future<String?> tokenPerangkat();
  Future<void> simpanTokenPerangkat(String? token);
  Future<String?> tokenPengguna();
  Future<void> simpanTokenPengguna(String? token);
  Future<String?> alamatServer();
  Future<void> simpanAlamatServer(String alamat);
}

/// Penyimpanan aman (Keychain / Keystore / DPAPI) untuk aplikasi sungguhan.
class PenyimpananTokenAman implements PenyimpananToken {
  PenyimpananTokenAman([FlutterSecureStorage? s]) : _s = s ?? const FlutterSecureStorage();
  final FlutterSecureStorage _s;

  static const _kPerangkat = 'tani99.token_perangkat';
  static const _kPengguna = 'tani99.token_pengguna';
  static const _kServer = 'tani99.alamat_server';

  Future<void> _tulis(String k, String? v) => v == null ? _s.delete(key: k) : _s.write(key: k, value: v);

  @override
  Future<String?> tokenPerangkat() => _s.read(key: _kPerangkat);
  @override
  Future<void> simpanTokenPerangkat(String? token) => _tulis(_kPerangkat, token);
  @override
  Future<String?> tokenPengguna() => _s.read(key: _kPengguna);
  @override
  Future<void> simpanTokenPengguna(String? token) => _tulis(_kPengguna, token);
  @override
  Future<String?> alamatServer() => _s.read(key: _kServer);
  @override
  Future<void> simpanAlamatServer(String alamat) => _tulis(_kServer, alamat);
}

/// Penyimpanan di memori, untuk test.
class PenyimpananTokenMemori implements PenyimpananToken {
  String? perangkat, pengguna, server;
  @override
  Future<String?> tokenPerangkat() async => perangkat;
  @override
  Future<void> simpanTokenPerangkat(String? token) async => perangkat = token;
  @override
  Future<String?> tokenPengguna() async => pengguna;
  @override
  Future<void> simpanTokenPengguna(String? token) async => pengguna = token;
  @override
  Future<String?> alamatServer() async => server;
  @override
  Future<void> simpanAlamatServer(String alamat) async => server = alamat;
}
