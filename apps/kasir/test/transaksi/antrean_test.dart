import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/transaksi/antrean_kirim.dart';

Transaksi _trx(int id) => Transaksi.dariJson({
      'id': id, 'nomor': 'T99-NGW-261217-00$id', 'dibuat_pada': '2026-12-17T09:00:00+07:00', 'status': 'selesai', 'tingkat': 'eceran', 'jumlah_item': 1,
      'total': 1000, 'dibayar': 1000, 'kembalian': 0, 'cetak_ulang': 0, 'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'N', 'jenis': 'cabang'},
      'kasir': {'id': 1, 'nama': 'K'}, 'pelanggan': null, 'baris': [], 'pembayaran': [],
    });

void main() {
  late PenyimpananMemori simpan;
  late List<String> kunciDikirim;
  late Object? Function() perilaku; // null = sukses, selain itu dilempar
  late List<int> berhasil;
  late List<String> gagal;
  late List<String> lamaDiproses;
  late DateTime sekarang;

  AntreanKirim buat() => AntreanKirim(
        simpan: simpan,
        kirim: (isi, kunci) async {
          kunciDikirim.add(kunci);
          final e = perilaku();
          if (e != null) throw e;
          return HasilKirimTransaksi(_trx(kunciDikirim.length), const {});
        },
        saatBerhasil: (item, hasil) => berhasil.add(hasil.transaksi.id),
        saatDitolak: (item, galat) => gagal.add(galat.pesan),
        saatLamaDiproses: (item) => lamaDiproses.add(item.kunci),
        jam: () => sekarang,
      );

  // Bentuk galat persis seperti jawaban server (middleware Idempotensi / TransaksiService).
  GalatApi sedangDiproses() =>
      GalatApi('Permintaan yang sama sedang diproses. Tunggu sebentar.', status: 409, data: {'kode': 'sedang_diproses'});

  setUp(() {
    simpan = PenyimpananMemori();
    kunciDikirim = [];
    berhasil = [];
    gagal = [];
    lamaDiproses = [];
    sekarang = DateTime(2026, 12, 17, 8);
    perilaku = () => null;
  });

  test('sukses langsung: antrean kosong lagi', () async {
    final a = buat();
    final h = await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {'x': 1}, keranjang: {}));
    expect(h, HasilAntrean.tersimpan);
    expect(berhasil, hasLength(1));
    expect(a.menunggu, 0);
  });

  test('koneksi putus: tetap di antrean, dikirim ulang dengan kunci SAMA, struk baru setelah tersimpan', () async {
    final a = buat();
    perilaku = () => GalatApi('putus', terputus: true);
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.menunggu);
    expect(berhasil, isEmpty, reason: 'belum ada struk sebelum server menyimpan');
    expect(a.menunggu, 1);

    perilaku = () => GalatApi('server', status: 503);
    await a.prosesSekali();
    expect(a.menunggu, 1);

    perilaku = () => null;
    await a.prosesSekali();
    expect(a.menunggu, 0);
    expect(berhasil, hasLength(1));
    expect(kunciDikirim.toSet(), {'k1'});
  });

  test('ditolak server (stok kurang): keluar dari antrean dan dilaporkan', () async {
    final a = buat();
    perilaku = () => GalatApi('Stok Decis tinggal 1.', status: 422);
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.ditolak);
    expect(gagal, ['Stok Decis tinggal 1.']);
    expect(a.menunggu, 0);
  });

  test('antrean bertahan setelah aplikasi dimulai ulang', () async {
    final a = buat();
    perilaku = () => GalatApi('putus', terputus: true);
    await a.kirimSekarang(ItemKirim(kunci: 'k9', isi: {'a': 1}, keranjang: {'b': 2}));

    perilaku = () => null;
    final b = buat();
    await b.muat();
    expect(b.menunggu, 1);
    await b.prosesSekali();
    expect(kunciDikirim.last, 'k9');
    expect(b.menunggu, 0);
  });

  // K-319: kiriman pertama melewati batas tunggu klien (20 dtk) tapi masih berjalan di server.
  test('409 sedang diproses: tetap di antrean, dikirim ulang dengan kunci SAMA, tidak masuk tahanan', () async {
    final a = buat();
    perilaku = () => GalatApi('putus', terputus: true); // batas tunggu klien habis
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.menunggu);

    perilaku = sedangDiproses;
    await a.prosesSekali();
    await a.prosesSekali();
    expect(a.menunggu, 1, reason: 'penjualan itu mungkin sudah tersimpan di server, jangan dibuang');
    expect(gagal, isEmpty, reason: 'tidak boleh dilaporkan ditolak / dipindah ke tahanan');
    expect(berhasil, isEmpty, reason: 'struk baru setelah server selesai');

    perilaku = () => null; // server selesai → kiriman ulang mendapat respons tersimpan (Idempotent-Replay)
    await a.prosesSekali();
    expect(a.menunggu, 0);
    expect(berhasil, hasLength(1), reason: 'struk tercetak sekali');
    expect(kunciDikirim.toSet(), {'k1'});
  });

  test('409 sedang diproses langsung saat Bayar: hasilnya menunggu, bukan ditolak', () async {
    final a = buat();
    perilaku = sedangDiproses;
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.menunggu);
    expect(gagal, isEmpty);
  });

  test('409 harga berubah tetap ditolak dan keluar dari antrean', () async {
    final a = buat();
    perilaku = () => GalatApi('Harga berubah. Keranjang diperbarui, periksa lagi sebelum membayar.', status: 409, data: {
          'harga': [
            {'satuan_produk_id': 1, 'harga_satuan': 38000, 'sumber_harga': 'eceran'}
          ]
        });
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.ditolak);
    expect(gagal, ['Harga berubah. Keranjang diperbarui, periksa lagi sebelum membayar.']);
    expect(a.menunggu, 0);
  });

  test('409 kunci dipakai untuk isi lain tetap ditolak', () async {
    final a = buat();
    perilaku = () => GalatApi('Idempotency-Key ini sudah dipakai untuk permintaan lain.', status: 409, data: {'kode': 'kunci_dipakai'});
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.ditolak);
    expect(a.menunggu, 0);
  });

  test('sedang diproses lebih dari 2 menit: kasir diingatkan sekali, penjualan tetap di antrean', () async {
    final a = buat();
    perilaku = sedangDiproses;
    await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {}));
    sekarang = sekarang.add(const Duration(minutes: 1));
    await a.prosesSekali();
    expect(lamaDiproses, isEmpty);

    sekarang = sekarang.add(const Duration(minutes: 1, seconds: 5));
    await a.prosesSekali();
    sekarang = sekarang.add(const Duration(minutes: 1));
    await a.prosesSekali();
    expect(lamaDiproses, ['k1'], reason: 'hanya sekali');
    expect(a.menunggu, 1);
    expect(gagal, isEmpty);
  });

  for (final kirimLambat in [false, true]) {
    test('B1: detak timer jatuh saat kirimSekarang masih menulis ke disk (kirim ${kirimLambat ? 'lambat' : 'cepat'}): tetap tersimpan, dikirim sekali', () async {
      final pelan = _PenyimpananPelan();
      final a = AntreanKirim(
        simpan: pelan,
        kirim: (isi, kunci) async {
          kunciDikirim.add(kunci);
          if (kirimLambat) await Future<void>.delayed(const Duration(milliseconds: 20));
          return HasilKirimTransaksi(_trx(1), const {});
        },
        saatBerhasil: (item, hasil) => berhasil.add(hasil.transaksi.id),
        saatDitolak: (item, galat) => gagal.add(galat.pesan),
      );
      final hasil = a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {}));
      await Future<void>.delayed(Duration.zero); // item sudah di antrean, tulis disk pertama belum selesai
      final timer = a.prosesSekali(); // detak timer berkala jatuh tepat di sini
      pelan.lepas();
      await timer;
      expect(await hasil, HasilAntrean.tersimpan, reason: 'jangan tampilkan "Menunggu koneksi…" untuk penjualan yang sudah tersimpan');
      expect(kunciDikirim, ['k1'], reason: 'tidak dikirim ganda');
      expect(berhasil, [1], reason: 'struk & laci tepat sekali');
      expect(a.menunggu, 0);
    });
  }
}

/// Tulis pertama tertahan sampai [lepas] dipanggil (meniru tulis berkas yang lambat di Windows).
class _PenyimpananPelan extends PenyimpananMemori {
  final _gerbang = Completer<void>();
  var _pertama = true;

  void lepas() => _gerbang.complete();

  @override
  Future<void> tulis(String nama, Object data) async {
    if (_pertama) {
      _pertama = false;
      await _gerbang.future;
    }
    await super.tulis(nama, data);
  }
}
