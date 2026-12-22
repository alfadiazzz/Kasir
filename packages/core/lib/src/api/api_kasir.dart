import '../model/tahap2.dart';
import '../model/tahap4.dart';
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

  /// Keputusan yang sudah lewat, terbaru dulu. Mengembalikan isi halaman dan apakah masih ada lagi.
  Future<(List<Persetujuan>, bool)> riwayatPersetujuan(int halaman) async {
    final r = await _api.get('/persetujuan', query: {'status': 'riwayat', 'page': halaman});
    return (_data(r).map(Persetujuan.dariJson).toList(), halaman < ((r['meta'] as Map)['last_page'] as int));
  }

  Future<void> setujui(int id, {String? catatan}) => _api.post('/persetujuan/$id/setujui', data: {'catatan': ?catatan});

  Future<void> tolak(int id, {String? catatan}) => _api.post('/persetujuan/$id/tolak', data: {'catatan': ?catatan});

  /// Opname: terapkan semua selisih.
  Future<void> setujuiOpname(int id) => _api.post('/persetujuan/$id/setujui', kunciIdempotensi: KlienApi.kunciBaru());

  /// Opname: kembalikan [barang] (id produk) untuk dihitung ulang; stok belum berubah.
  Future<void> kembalikanOpname(int id, List<int> barang, {String? catatan}) =>
      _api.post('/persetujuan/$id/tolak', data: {'barang': barang, 'catatan': ?catatan}, kunciIdempotensi: KlienApi.kunciBaru());

  Future<Persetujuan> persetujuan(int id) async => Persetujuan.dariJson(_satu(await _api.get('/persetujuan/$id')));

  // Tahap 4 · Bon & poin
  Future<DaftarBon> bonPelanggan(int pelangganId, {bool semua = false}) async =>
      DaftarBon.dariJson(_satu(await _api.get('/pelanggan/$pelangganId/bon', query: {if (semua) 'semua': 1})));

  Future<(int, List<RiwayatPoin>)> poinPelanggan(int pelangganId) async {
    final d = _satu(await _api.get('/pelanggan/$pelangganId/poin'));
    return (d['saldo_poin'] as int, ((d['riwayat'] as List?) ?? const []).map((e) => RiwayatPoin.dariJson((e as Map).cast<String, dynamic>())).toList());
  }

  /// Bon terlama (Owner/Admin).
  Future<List<BonPelanggan>> daftarBon({int? lokasi}) async => _data(await _api.get('/bon', query: {'lokasi': ?lokasi})).map(BonPelanggan.dariJson).toList();

  Future<RingkasanPiutang> ringkasanPiutang() async => RingkasanPiutang.dariJson(_satu(await _api.get('/bon/ringkasan')));

  /// Minta izin Owner dari HP untuk bon lewat batas. Status ditanya lewat [persetujuan].
  Future<Persetujuan> mintaIzinBon({required int pelangganId, required int bon}) async =>
      Persetujuan.dariJson(_satu(await _api.post('/persetujuan/bon', data: {'pelanggan_id': pelangganId, 'bon': bon})));

  Future<void> batalkanPersetujuan(int id) => _api.post('/persetujuan/$id/batalkan');

  // Pelunasan
  Future<Pelunasan> bayarBon(Map<String, dynamic> isi, {required String kunci}) async =>
      Pelunasan.dariJson(_satu(await _api.post('/pelunasan', data: isi, kunciIdempotensi: kunci)));

  Future<List<Pelunasan>> daftarPelunasan({Map<String, dynamic>? query}) async => _data(await _api.get('/pelunasan', query: query)).map(Pelunasan.dariJson).toList();

  Future<Pelunasan> batalkanPelunasan(int id, {required String token, required String alasan}) async =>
      Pelunasan.dariJson(_satu(await _api.post('/pelunasan/$id/batalkan', data: {'token': token, 'alasan': alasan})));

  Future<Pelunasan> cetakUlangPelunasan(int id) async => Pelunasan.dariJson(_satu(await _api.post('/pelunasan/$id/cetak-ulang')));

  // Retur
  Future<CariRetur> cariRetur(String nomor) async => CariRetur.dariJson(_satu(await _api.get('/retur/cari', query: {'nomor': nomor})));

  Future<Retur> ajukanRetur(Map<String, dynamic> isi, {required String kunci}) async =>
      Retur.dariJson(_satu(await _api.post('/retur', data: isi, kunciIdempotensi: kunci)));

  Future<Retur> prosesRetur(int id, {String? metodeUang, String? referensi, required String kunci}) async => Retur.dariJson(
      _satu(await _api.post('/retur/$id/proses', data: {'metode_uang': ?metodeUang, 'referensi': ?referensi}, kunciIdempotensi: kunci)));

  Future<Retur> batalkanRetur(int id, {String? token, required String alasan}) async =>
      Retur.dariJson(_satu(await _api.post('/retur/$id/batalkan', data: {'token': ?token, 'alasan': alasan})));

  Future<List<Retur>> daftarRetur({Map<String, dynamic>? query}) async => _data(await _api.get('/retur', query: query)).map(Retur.dariJson).toList();

  Future<Retur> cetakUlangRetur(int id) async => Retur.dariJson(_satu(await _api.post('/retur/$id/cetak-ulang')));
}
