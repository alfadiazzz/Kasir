import '../model/tahap2.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/sesi.dart';
import 'klien_api.dart';

final apiKasirProvider = Provider<ApiKasir>((ref) => ApiKasir(ref.watch(klienApiProvider)));

/// Pemanggilan endpoint Tahap 2 dengan model bertipe. Galat dilempar sebagai [GalatApi].
class ApiKasir {
  ApiKasir(this._api);

  final KlienApi _api;

  List<Map<String, dynamic>> _data(Map<String, dynamic> r) =>
      ((r['data'] as List?) ?? const []).map((e) => (e as Map).cast<String, dynamic>()).toList();
  Map<String, dynamic> _satu(Map<String, dynamic> r) => (r['data'] as Map).cast<String, dynamic>();

  // Katalog
  Future<HalamanKatalog> halamanKatalog({String? sejak, int? setelah, int batas = 1000}) async => HalamanKatalog.dariJson(_satu(await _api.get('/katalog/sinkron', query: {
        'sejak': ?sejak,
        'setelah': ?setelah,
        'batas': batas,
      })));

  // Transaksi. `kunci` HARUS dipakai ulang saat mengirim ulang transaksi yang sama.
  Future<HasilKirimTransaksi> kirimTransaksi(Map<String, dynamic> isi, {required String kunci}) async {
    final d = _satu(await _api.post('/transaksi', data: isi, kunciIdempotensi: kunci));
    final stok = <String, String>{
      for (final s in (d['stok_terbaru'] as List? ?? const [])) (s as Map)['produk_id'].toString(): s['tersedia'].toString(),
    };
    return HasilKirimTransaksi(Transaksi.dariJson(d), stok);
  }

  Future<List<Transaksi>> daftarTransaksi({Map<String, dynamic>? query}) async =>
      _data(await _api.get('/transaksi', query: query)).map(Transaksi.dariJson).toList();

  Future<Transaksi> transaksi(int id) async => Transaksi.dariJson(_satu(await _api.get('/transaksi/$id')));

  Future<Transaksi> cetakUlang(int id) async => Transaksi.dariJson(_satu(await _api.post('/transaksi/$id/cetak-ulang')));

  Future<Transaksi> batalkanTransaksi(int id, {required String token, required String alasan}) async =>
      Transaksi.dariJson(_satu(await _api.post('/transaksi/$id/batalkan', data: {'token': token, 'alasan': alasan})));

  Future<TokenOtorisasi> mintaOtorisasi({required String pin, required String aksi, String? subjek}) async =>
      TokenOtorisasi.dariJson(_satu(await _api.post('/otorisasi', data: {'pin': pin, 'aksi': aksi, 'subjek': ?subjek})));

  // Kas
  Future<KasAktif> kasAktif() async {
    final r = await _api.get('/kas/aktif');
    SesiKas? s(Object? o) => o is Map ? SesiKas.dariJson(o.cast<String, dynamic>()) : null;
    return KasAktif(aktif: s(r['data']), belumDitutup: s(r['belum_ditutup']));
  }

  Future<SesiKas> bukaKas(int modalAwal) async => SesiKas.dariJson(_satu(await _api.post('/kas/buka', data: {'modal_awal': modalAwal})));

  Future<SesiKas> ringkasanKas(int id) async => SesiKas.dariJson(_satu(await _api.get('/kas/$id/ringkasan')));

  Future<void> catatPengeluaran(int id, {required int jumlah, required String keterangan}) =>
      _api.post('/kas/$id/pengeluaran', data: {'jumlah': jumlah, 'keterangan': keterangan});

  Future<SesiKas> tutupKas(int id, {Map<String, int>? rincian, int? uangDihitung, String? catatan}) async =>
      SesiKas.dariJson(_satu(await _api.post('/kas/$id/tutup', data: {
        'rincian': ?rincian,
        'uang_dihitung': ?uangDihitung,
        'catatan': ?catatan,
      })));

  Future<List<SesiKas>> daftarKas({Map<String, dynamic>? query}) async => _data(await _api.get('/kas', query: query)).map(SesiKas.dariJson).toList();

  // Pelanggan & rekening
  Future<List<Pelanggan>> daftarPelanggan({String? cari}) async =>
      _data(await _api.get('/pelanggan', query: {if (cari != null && cari.isNotEmpty) 'cari': cari})).map(Pelanggan.dariJson).toList();

  Future<Pelanggan> tambahPelanggan({required String nama, String? noHp, String? alamat, String? tingkat}) async =>
      Pelanggan.dariJson(_satu(await _api.post('/pelanggan', data: {'nama': nama, 'no_hp': ?noHp, 'alamat': ?alamat, 'tingkat': ?tingkat})));

  Future<Pelanggan> ubahPelanggan(int id, Map<String, dynamic> isi) async => Pelanggan.dariJson(_satu(await _api.patch('/pelanggan/$id', data: isi)));

  Future<List<Rekening>> daftarRekening() async => _data(await _api.get('/rekening')).map(Rekening.dariJson).toList();

  Future<Rekening> tambahRekening({required String bank, required String nomor, required String atasNama}) async =>
      Rekening.dariJson(_satu(await _api.post('/rekening', data: {'bank': bank, 'nomor': nomor, 'atas_nama': atasNama})));

  Future<Rekening> ubahRekening(int id, Map<String, dynamic> isi) async => Rekening.dariJson(_satu(await _api.patch('/rekening/$id', data: isi)));

  /// Detail pelanggan + riwayat belanja di semua cabang (50 terakhir).
  Future<(Pelanggan, List<Map<String, dynamic>>)> detailPelanggan(int id) async {
    final d = _satu(await _api.get('/pelanggan/$id'));
    return (Pelanggan.dariJson(d), ((d['riwayat'] as List?) ?? const []).map((e) => (e as Map).cast<String, dynamic>()).toList());
  }

  // Stok & pengajuan harga
  /// Stok per batch di semua lokasi + kiriman yang masih dalam perjalanan (surat jalan berstatus dikirim).
  Future<(List<BatchStokInfo>, List<Map<String, dynamic>>)> stokPerBatch(int produkId) async {
    final r = await _api.get('/stok', query: {'produk_id': produkId});
    return (_data(r).map(BatchStokInfo.dariJson).toList(), ((r['dalam_perjalanan'] as List?) ?? const []).map((e) => (e as Map).cast<String, dynamic>()).toList());
  }

  Future<Persetujuan> ajukanHarga({required int satuanId, required String tingkat, required int hargaBaru, required String alasan, String? berlakuSampai}) async =>
      Persetujuan.dariJson(_satu(await _api.post('/pengajuan-harga', data: {
        'satuan_produk_id': satuanId,
        'tingkat': tingkat,
        'harga_baru': hargaBaru,
        'alasan': alasan,
        'berlaku_sampai': ?berlakuSampai,
      })));

  /// Pengajuan harga milik lokasi ini (semua status), terbaru dulu.
  Future<List<Persetujuan>> pengajuanSaya() async => _data(await _api.get('/pengajuan-harga')).map(Persetujuan.dariJson).toList();

  // Pengaturan toko (semua pengguna boleh membaca)
  Future<Map<String, String>> pengaturan() async => {
        for (final e in _data(await _api.get('/pengaturan'))) e['kunci'] as String: e['nilai'].toString(),
      };

  // Persetujuan
  Future<List<Persetujuan>> persetujuanMenunggu() async => _data(await _api.get('/persetujuan', query: {'status': 'menunggu'})).map(Persetujuan.dariJson).toList();

  Future<void> setujui(int id, {String? catatan}) => _api.post('/persetujuan/$id/setujui', data: {'catatan': ?catatan});

  Future<void> tolak(int id, {String? catatan}) => _api.post('/persetujuan/$id/tolak', data: {'catatan': ?catatan});
}
