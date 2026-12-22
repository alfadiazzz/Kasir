import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';

import 'penyimpanan_token.dart';

/// Kesalahan dari server atau jaringan, dengan pesan Bahasa Indonesia
/// yang siap ditampilkan ke pengguna (desain.md §6: jangan tampilkan kode mentah).
class GalatApi implements Exception {
  GalatApi(this.pesan, {this.status, this.galat = const {}, this.terputus = false, this.data = const {}});

  final String pesan;
  final int? status;

  /// Galat per kolom dari validasi server: {"nama": ["Nama wajib diisi."]}.
  final Map<String, List<String>> galat;

  /// Isi `data` dari galat aturan bisnis, mis. 409 `{harga: [...]}` atau 422 `{kurang: [...]}`.
  final Map<String, dynamic> data;

  /// true kalau penyebabnya koneksi (bukan ditolak server).
  final bool terputus;

  bool get tidakBerwenang => status == 401;

  /// Kode mesin dari server (`data.kode`), mis. `sedang_diproses` atau `kunci_dipakai`. Pesan tetap untuk manusia.
  String? get kode => data['kode'] is String ? data['kode'] as String : null;

  /// 409 dari middleware Idempotensi: request dengan kunci yang sama masih berjalan di server (K-319).
  /// Bukan penolakan: tunggu lalu kirim ulang dengan kunci yang SAMA.
  bool get sedangDiproses => status == 409 && kode == 'sedang_diproses';

  @override
  String toString() => pesan;
}

/// Klien HTTP untuk API Tani 99 (`/api/v1`).
///
/// - Memakai token pengguna kalau sudah login, kalau belum memakai token perangkat.
/// - Setiap POST/PUT/PATCH/DELETE membawa `Idempotency-Key` (UUID) supaya
///   pengiriman ulang tidak tercatat dua kali (prd.md §8).
class KlienApi {
  KlienApi({required String alamatServer, required this.token, Dio? dio, this.versiAplikasi = '0.0.0'})
      : _dio = dio ?? Dio() {
    aturAlamat(alamatServer);
    _dio.options
      ..connectTimeout = const Duration(seconds: 8)
      ..receiveTimeout = const Duration(seconds: 20)
      ..headers['Accept'] = 'application/json';
  }

  final Dio _dio;
  final PenyimpananToken token;
  final String versiAplikasi;
  static const _uuid = Uuid();

  /// Alamat server, mis. "https://tani99.example.id". Bisa diganti saat pendaftaran perangkat.
  void aturAlamat(String alamatServer) {
    if (alamatServer.trim().isEmpty) return;
    _dio.options.baseUrl = '${alamatServer.trim().replaceAll(RegExp(r'/+$'), '')}/api/v1';
  }

  Future<Map<String, dynamic>> get(String jalur, {Map<String, dynamic>? query}) =>
      _kirim('GET', jalur, query: query);

  Future<Map<String, dynamic>> post(String jalur, {Object? data, String? kunciIdempotensi}) =>
      _kirim('POST', jalur, data: data, kunci: kunciIdempotensi);

  Future<Map<String, dynamic>> patch(String jalur, {Object? data, String? kunciIdempotensi}) =>
      _kirim('PATCH', jalur, data: data, kunci: kunciIdempotensi);

  Future<Map<String, dynamic>> put(String jalur, {Object? data, String? kunciIdempotensi}) =>
      _kirim('PUT', jalur, data: data, kunci: kunciIdempotensi);

  Future<Map<String, dynamic>> delete(String jalur, {String? kunciIdempotensi}) =>
      _kirim('DELETE', jalur, kunci: kunciIdempotensi);

  /// Unggah satu berkas (multipart, field `file`), mis. impor CSV/Excel.
  Future<Map<String, dynamic>> unggah(String jalur, {required List<int> isi, required String namaFile}) =>
      _kirim('POST', jalur, data: FormData.fromMap({'file': MultipartFile.fromBytes(isi, filename: namaFile)}));

  /// Unduh berkas; mengembalikan isi dan nama berkas dari server. Batas tunggunya lebih panjang karena berkasnya dibuat dulu.
  Future<(Uint8List, String)> unduh(String jalur, {Map<String, dynamic>? query}) async {
    try {
      final r = await _dio.request<List<int>>(
        jalur,
        queryParameters: query,
        options: Options(method: 'GET', headers: await _kepala(), responseType: ResponseType.bytes, receiveTimeout: const Duration(minutes: 3)),
      );
      final nama = RegExp('filename="?([^";]+)"?').firstMatch(r.headers.value('content-disposition') ?? '')?.group(1);
      return (Uint8List.fromList(r.data!), nama ?? jalur.split('/').last);
    } on DioException catch (e) {
      // Galat server tetap JSON, tetapi diterima sebagai byte.
      final isi = e.response?.data;
      if (isi is List<int>) {
        try {
          e.response!.data = jsonDecode(utf8.decode(isi));
        } on FormatException {
          // Bukan JSON (mis. halaman galat proxy): pakai pesan umum.
        }
      }
      throw _ubahGalat(e);
    }
  }

  Future<Map<String, dynamic>> _kepala() async {
    final bearer = await token.tokenPengguna() ?? await token.tokenPerangkat();
    return {'X-Versi-Aplikasi': versiAplikasi, if (bearer != null) 'Authorization': 'Bearer $bearer'};
  }

  /// Kunci idempotensi baru. Simpan dan pakai ulang saat mencoba ulang request yang sama.
  static String kunciBaru() => _uuid.v4();

  Future<Map<String, dynamic>> _kirim(
    String metode,
    String jalur, {
    Object? data,
    Map<String, dynamic>? query,
    String? kunci,
  }) async {
    final headers = <String, dynamic>{
      ...await _kepala(),
      if (metode != 'GET') 'Idempotency-Key': kunci ?? kunciBaru(),
    };
    try {
      final r = await _dio.request<dynamic>(
        jalur,
        data: data,
        queryParameters: query,
        options: Options(method: metode, headers: headers),
      );
      final isi = r.data;
      if (isi is Map<String, dynamic>) return isi;
      return {'data': isi};
    } on DioException catch (e) {
      throw _ubahGalat(e);
    }
  }

  GalatApi _ubahGalat(DioException e) {
    final r = e.response;
    if (r == null) {
      return GalatApi('Koneksi terputus. Periksa internet lalu coba lagi.', terputus: true);
    }
    final isi = r.data;
    var pesan = 'Terjadi kesalahan di server (${r.statusCode}). Coba lagi sebentar lagi.';
    var galat = <String, List<String>>{};
    var data = <String, dynamic>{};
    if (isi is Map) {
      if (isi['data'] is Map) data = (isi['data'] as Map).cast<String, dynamic>();
      if (isi['pesan'] is String) pesan = isi['pesan'] as String;
      final g = isi['galat'];
      if (g is Map) {
        galat = g.map((k, v) => MapEntry(k.toString(), (v as List).map((x) => x.toString()).toList()));
      }
    }
    return GalatApi(pesan, status: r.statusCode, galat: galat, data: data);
  }
}
