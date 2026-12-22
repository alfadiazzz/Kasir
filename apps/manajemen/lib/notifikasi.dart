import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Notifikasi HP untuk permintaan persetujuan. Dipisah dari Firebase supaya test bisa memakai yang palsu.
abstract class PenerimaNotif {
  /// Meminta izin notifikasi dan mengembalikan alamat HP ini. Null = Firebase belum disiapkan atau izin ditolak.
  Future<String?> mulai();

  /// Alamat baru dari Firebase; harus didaftarkan ulang ke server.
  Stream<String> get alamatBaru;

  /// Teks notifikasi yang datang saat aplikasi sedang terbuka.
  Stream<String> get masuk;

  /// Notifikasi diketuk, termasuk ketukan yang membuka aplikasi.
  Stream<void> get diketuk;
}

/// Null = tanpa notifikasi (Mac, test). Mac memakai badge dan penyegaran otomatis.
final penerimaNotifProvider = Provider<PenerimaNotif?>((ref) => null);

PenerimaNotif? penerimaUntukPerangkatIni() => Platform.isAndroid || Platform.isIOS ? NotifFirebase() : null;

class NotifFirebase implements PenerimaNotif {
  final _alamat = StreamController<String>.broadcast();
  final _masuk = StreamController<String>.broadcast();
  final _diketuk = StreamController<void>.broadcast();

  /// Firebase disiapkan sekali seumur aplikasi, walau penggunanya berganti.
  late final Future<bool> _siap = _siapkan();

  Future<bool> _siapkan() async {
    try {
      await Firebase.initializeApp();
    } on Object catch (e) {
      // google-services.json / GoogleService-Info.plist belum dipasang. Aplikasi tetap jalan tanpa notifikasi.
      debugPrint('Notifikasi mati, Firebase belum disiapkan: $e');
      return false;
    }
    final m = FirebaseMessaging.instance;
    // Penggantinya (alamat FID) belum didukung kreait/firebase-php di server; token tetap berlaku.
    // ignore: deprecated_member_use
    m.onTokenRefresh.listen(_alamat.add);
    FirebaseMessaging.onMessage.listen((p) => _masuk.add(p.notification?.body ?? 'Ada permintaan persetujuan baru.'));
    FirebaseMessaging.onMessageOpenedApp.listen((_) => _diketuk.add(null));
    return true;
  }

  @override
  Future<String?> mulai() async {
    if (!await _siap) return null;
    try {
      final m = FirebaseMessaging.instance;
      if (await m.getInitialMessage() != null) _diketuk.add(null);
      final izin = await m.requestPermission();
      if (izin.authorizationStatus == AuthorizationStatus.denied) return null;
      // ignore: deprecated_member_use
      return await m.getToken();
    } on Object catch (e) {
      debugPrint('Alamat notifikasi tidak didapat: $e');
      return null;
    }
  }

  @override
  Stream<String> get alamatBaru => _alamat.stream;
  @override
  Stream<String> get masuk => _masuk.stream;
  @override
  Stream<void> get diketuk => _diketuk.stream;
}
