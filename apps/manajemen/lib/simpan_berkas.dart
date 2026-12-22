import 'dart:io';
import 'dart:typed_data';

import 'package:file_selector/file_selector.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

const _xlsx = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

/// Simpan berkas Excel: dialog simpan di Mac, lembar bagikan di HP. True = tersimpan/terbagikan, false = dibatalkan.
typedef SimpanBerkas = Future<bool> Function(Uint8List isi, String nama, Rect asal);

final simpanBerkasProvider = Provider<SimpanBerkas>((ref) => _simpan);

Future<bool> _simpan(Uint8List isi, String nama, Rect asal) async {
  final berkas = XFile.fromData(isi, mimeType: _xlsx, name: nama);
  if (Platform.isAndroid || Platform.isIOS) {
    final r = await SharePlus.instance.share(ShareParams(files: [berkas], fileNameOverrides: [nama], sharePositionOrigin: asal));
    return r.status == ShareResultStatus.success;
  }
  final tujuan = await getSaveLocation(suggestedName: nama, acceptedTypeGroups: const [XTypeGroup(label: 'Excel', extensions: ['xlsx'])]);
  if (tujuan == null) return false;
  await berkas.saveTo(tujuan.path);
  return true;
}
