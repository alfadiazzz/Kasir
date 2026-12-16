import 'dart:convert';
import 'dart:io';

import 'package:path_provider/path_provider.dart';

/// Penyimpanan JSON lokal per komputer (katalog, keranjang, transaksi ditahan, antrean kirim, setelan).
/// Diputuskan JSON, bukan drift: data kecil (10.000 produk ≈ 5 MB), diindeks di memori, tanpa pustaka native.
abstract class Penyimpanan {
  Future<Object?> baca(String nama);
  Future<void> tulis(String nama, Object data);
}

class PenyimpananMemori implements Penyimpanan {
  final Map<String, String> isi = {};

  @override
  Future<Object?> baca(String nama) async => isi[nama] == null ? null : jsonDecode(isi[nama]!);

  @override
  Future<void> tulis(String nama, Object data) async => isi[nama] = jsonEncode(data);
}

/// Satu berkas per nama di folder dukungan aplikasi. Tulis ke berkas sementara lalu ganti nama,
/// jadi mati listrik saat menulis tidak merusak data yang lama.
class PenyimpananBerkas implements Penyimpanan {
  PenyimpananBerkas([this._folder]);

  Directory? _folder;

  Future<File> _berkas(String nama) async {
    _folder ??= await getApplicationSupportDirectory();
    await _folder!.create(recursive: true);
    return File('${_folder!.path}${Platform.pathSeparator}$nama.json');
  }

  @override
  Future<Object?> baca(String nama) async {
    final f = await _berkas(nama);
    if (!await f.exists()) return null;
    try {
      return jsonDecode(await f.readAsString());
    } on FormatException {
      return null; // berkas rusak: perlakukan sebagai kosong, katalog akan disinkron ulang
    }
  }

  @override
  Future<void> tulis(String nama, Object data) async {
    final f = await _berkas(nama);
    final sementara = File('${f.path}.tmp');
    await sementara.writeAsString(jsonEncode(data), flush: true);
    await sementara.rename(f.path);
  }
}
