import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/sesi.dart';
import '../model/model.dart';
import '../model/tahap2.dart';
import '../model/tahap3.dart';
import '../model/tahap6.dart';
import 'klien_api.dart';

final apiGudangProvider = Provider<ApiGudang>((ref) => ApiGudang(ref.watch(klienApiProvider)));

/// Endpoint Tahap 3 (gudang). Kunci idempotensi untuk simpan/kirim/terima diberikan pemanggil
/// dan dipakai ulang saat mencoba lagi supaya tidak tercatat dua kali.
class ApiGudang {
  ApiGudang(this._api);

  final KlienApi _api;

  List<Map<String, dynamic>> _data(Map<String, dynamic> r) =>
      ((r['data'] as List?) ?? const []).map((e) => (e as Map).cast<String, dynamic>()).toList();
  Map<String, dynamic> _satu(Map<String, dynamic> r) => (r['data'] as Map).cast<String, dynamic>();

  /// null kalau barcode belum terdaftar (404).
  Future<HasilScan?> scan(String kode) async {
    try {
      return HasilScan.dariJson(await _api.get('/barcode/${Uri.encodeComponent(kode)}'));
    } on GalatApi catch (e) {
      if (e.status == 404) return null;
      rethrow;
    }
  }

  Future<List<ProdukGudang>> cariProduk(String cari) async =>
      _data(await _api.get('/produk', query: {'cari': cari, 'per_halaman': 20})).map(ProdukGudang.dariJson).toList();

  Future<List<Lokasi>> lokasi() async => _data(await _api.get('/lokasi')).map(Lokasi.dariJson).toList();

  Future<RingkasanGudang> ringkasan({int? lokasi}) async =>
      RingkasanGudang.dariJson(_satu(await _api.get('/stok/ringkasan-gudang', query: {'lokasi': ?lokasi})));

  // Supplier
  Future<List<Supplier>> supplier({String? cari, bool semua = false}) async =>
      _data(await _api.get('/supplier', query: {if (cari != null && cari.isNotEmpty) 'cari': cari, if (semua) 'semua': 1})).map(Supplier.dariJson).toList();

  Future<Supplier> tambahSupplier({required String nama, String? telepon, String? alamat}) async =>
      Supplier.dariJson(_satu(await _api.post('/supplier', data: {'nama': nama, 'telepon': ?telepon, 'alamat': ?alamat})));

  Future<Supplier> ubahSupplier(int id, Map<String, dynamic> isi) async => Supplier.dariJson(_satu(await _api.patch('/supplier/$id', data: isi)));

  // Barang masuk
  Future<Penerimaan> simpanPenerimaan(Map<String, dynamic> isi, {required String kunci}) async =>
      Penerimaan.dariJson(_satu(await _api.post('/penerimaan', data: isi, kunciIdempotensi: kunci)));

  Future<List<Penerimaan>> daftarPenerimaan({String? tanggal}) async =>
      _data(await _api.get('/penerimaan', query: {'tanggal': ?tanggal})).map(Penerimaan.dariJson).toList();

  Future<Penerimaan> batalkanPenerimaan(int id, {required String alasan, String? token}) async =>
      Penerimaan.dariJson(_satu(await _api.post('/penerimaan/$id/batalkan', data: {'alasan': alasan, 'token': ?token})));

  Future<TokenOtorisasi> otorisasi({required String pin, required String aksi, String? subjek}) async =>
      TokenOtorisasi.dariJson(_satu(await _api.post('/otorisasi', data: {'pin': pin, 'aksi': aksi, 'subjek': ?subjek})));

  Future<ProdukGudang> buatProdukDraft({required String nama, required String satuanDasar, required bool punyaKedaluwarsa, String? barcode}) async =>
      ProdukGudang.dariJson(_satu(await _api.post('/produk/draft', data: {
        'nama': nama,
        'satuan_dasar': satuanDasar,
        'punya_kedaluwarsa': punyaKedaluwarsa,
        'barcode': ?barcode,
      })));

  Future<ProdukGudang> hubungkanBarcode(int produkId, {required int satuanId, required String barcode}) async =>
      ProdukGudang.dariJson(_satu(await _api.post('/produk/$produkId/hubungkan-barcode', data: {'satuan_produk_id': satuanId, 'barcode': barcode})));

  // Surat jalan
  Future<List<SuratJalan>> daftarSuratJalan({String? status, String? arah, bool selisih = false, String? tanggal}) async =>
      _data(await _api.get('/surat-jalan', query: {'status': ?status, 'arah': ?arah, if (selisih) 'selisih': 1, 'tanggal': ?tanggal})).map(SuratJalan.dariJson).toList();

  Future<SuratJalan> suratJalan(int id) async => SuratJalan.dariJson(_satu(await _api.get('/surat-jalan/$id')));

  /// [baris]: {satuan_produk_id, jumlah}. Staf cabang: tujuan otomatis pusat.
  Future<SuratJalan> buatSuratJalan({int? tujuanId, String? catatan, List<Map<String, dynamic>> baris = const []}) async =>
      SuratJalan.dariJson(_satu(await _api.post('/surat-jalan', data: {'tujuan_lokasi_id': ?tujuanId, 'catatan': ?catatan, 'baris': baris})));

  Future<SuratJalan> ubahSuratJalan(int id, {String? catatan, List<Map<String, dynamic>>? baris}) async =>
      SuratJalan.dariJson(_satu(await _api.patch('/surat-jalan/$id', data: {'catatan': ?catatan, 'baris': ?baris})));

  Future<SuratJalan> batalSuratJalan(int id) async => SuratJalan.dariJson(_satu(await _api.post('/surat-jalan/$id/batal')));

  Future<SuratJalan> kirimSuratJalan(int id, List<Map<String, dynamic>> baris, {required String kunci}) async =>
      SuratJalan.dariJson(_satu(await _api.post('/surat-jalan/$id/kirim', data: {'baris': baris}, kunciIdempotensi: kunci)));

  /// [baris]: {produk_id, baik, rusak?, alasan?} dalam satuan dasar.
  Future<SuratJalan> terimaSuratJalan(int id, List<Map<String, dynamic>> baris, {required String kunci}) async =>
      SuratJalan.dariJson(_satu(await _api.post('/surat-jalan/$id/terima', data: {'baris': baris}, kunciIdempotensi: kunci)));

  Future<SuratJalan> selisihDicek(int id) async => SuratJalan.dariJson(_satu(await _api.post('/surat-jalan/$id/selisih-dicek')));

  // Permintaan barang
  Future<List<PermintaanBarang>> daftarPermintaan({String? status}) async =>
      _data(await _api.get('/permintaan-barang', query: {'status': ?status})).map(PermintaanBarang.dariJson).toList();

  Future<PermintaanBarang> mintaBarang(List<Map<String, dynamic>> baris, {String? catatan, required String kunci}) async =>
      PermintaanBarang.dariJson(_satu(await _api.post('/permintaan-barang', data: {'baris': baris, 'catatan': ?catatan}, kunciIdempotensi: kunci)));

  Future<SuratJalan> prosesPermintaan(int id) async => SuratJalan.dariJson(_satu(await _api.post('/permintaan-barang/$id/proses')));

  Future<void> tolakPermintaan(int id, {required String alasan}) => _api.post('/permintaan-barang/$id/tolak', data: {'alasan': alasan});

  /// Detail beserta stok cabang dan sisa pusat, untuk yang memutuskan (Kasir Toko Pusat dan Admin).
  Future<PermintaanBarang> permintaan(int id) async => PermintaanBarang.dariJson(_satu(await _api.get('/permintaan-barang/$id')));

  Future<int> jumlahPermintaanMenunggu() async => _satu(await _api.get('/permintaan-barang/menunggu'))['jumlah'] as int;

  /// [baris]: {id, jumlah} untuk semua baris permintaan; 0 = tidak diberikan.
  Future<void> setujuiPermintaan(int id, List<Map<String, dynamic>> baris) => _api.post('/permintaan-barang/$id/setujui', data: {'baris': baris});

  /// Persetujuan ditarik: permintaan menunggu lagi dan jatah cabangnya lepas.
  Future<void> kembalikanPermintaan(int id, {required String catatan}) => _api.post('/permintaan-barang/$id/kembalikan', data: {'catatan': catatan});

  // Stok opname (Tahap 6)
  /// Sesi yang belum selesai di lokasi PDA ini; null kalau tidak ada.
  Future<SesiOpname?> opnameAktif() async {
    final d = (await _api.get('/opname/aktif'))['data'];
    return d == null ? null : SesiOpname.dariJson((d as Map).cast<String, dynamic>());
  }

  Future<List<(int, String)>> kategori() async => _data(await _api.get('/kategori')).map((k) => (k['id'] as int, k['nama'] as String)).toList();

  /// Selain [hitungOpname], keadaan sesi di server sudah menolak pengulangan, jadi kuncinya cukup baru tiap kali.
  Future<SesiOpname> _opname(String jalur, [Map<String, dynamic>? isi, String? kunci]) async =>
      SesiOpname.dariJson(_satu(await _api.post('/opname$jalur', data: isi, kunciIdempotensi: kunci ?? KlienApi.kunciBaru())));

  Future<SesiOpname> mulaiOpname(String cakupan, {int? kategoriId}) => _opname('', {'cakupan': cakupan, 'kategori_id': ?kategoriId});

  Future<BarangOpname> barangOpname(int id, int produkId) async => BarangOpname.dariJson(_satu(await _api.get('/opname/$id/barang/$produkId')));

  Future<List<BarangBelum>> belumOpname(int id) async => _data(await _api.get('/opname/$id/belum')).map(BarangBelum.dariJson).toList();

  /// [mode]: baru | tambah | ganti. [kunci] dipakai ulang saat mencoba lagi supaya "tambah" tidak tercatat dua kali.
  Future<SesiOpname> hitungOpname(int id, {required int produkId, required int penanda, required String mode, required List<HitunganTanggal> tanggal, required String kunci}) =>
      _opname('/$id/hitung', {'produk_id': produkId, 'penanda': penanda, 'mode': mode, 'tanggal': [for (final t in tanggal) t.keJson()]}, kunci);

  Future<SesiOpname> opnameTidakAda(int id, {required int produkId, required int penanda}) => _opname('/$id/tidak-ada', {'produk_id': produkId, 'penanda': penanda});

  Future<SesiOpname> tutupOpname(int id) => _opname('/$id/tutup');

  Future<RingkasanSelisih> selisihOpname(int id) async => RingkasanSelisih.dariJson(_satu(await _api.get('/opname/$id/selisih')));

  Future<SesiOpname> alasanOpname(int id, List<SelisihTanggal> baris) =>
      _opname('/$id/alasan', {'baris': [for (final b in baris) {'id': b.id, 'alasan': b.alasan, 'catatan': ?b.catatan}]});

  Future<SesiOpname> kirimOpname(int id) => _opname('/$id/kirim');

  Future<SesiOpname> batalkanOpname(int id) => _opname('/$id/batalkan');

  // Stok info
  /// `disembunyikan`: lokasi ini sedang diopname, jadi server tidak mengirim jumlahnya (K-613).
  Future<(List<InfoStok>, bool disembunyikan)> hampirEd({int? lokasi}) => _infoStok('/stok/hampir-ed', lokasi);

  Future<(List<InfoStok>, bool disembunyikan)> menipis({int? lokasi}) => _infoStok('/stok/menipis', lokasi);

  Future<(List<InfoStok>, bool)> _infoStok(String url, int? lokasi) async {
    final r = await _api.get(url, query: {'lokasi': ?lokasi});
    return (_data(r).map(InfoStok.dariJson).toList(), r['disembunyikan'] == true);
  }

  /// Stok per batch semua lokasi + yang sedang dalam perjalanan + lokasi (id → nama) yang angkanya disembunyikan selama opname (K-613).
  Future<(List<BatchStokInfo>, List<Map<String, dynamic>>, Map<int, String>)> cekStok(int produkId) async {
    final r = await _api.get('/stok', query: {'produk_id': produkId});
    List<Map<String, dynamic>> daftar(String kunci) => [for (final e in (r[kunci] as List?) ?? const []) (e as Map).cast<String, dynamic>()];
    return (_data(r).map(BatchStokInfo.dariJson).toList(), daftar('dalam_perjalanan'), {for (final l in daftar('disembunyikan')) l['id'] as int: l['nama'] as String});
  }

  Future<List<Map<String, dynamic>>> stokMinimum(int lokasi) async => _data(await _api.get('/stok-minimum', query: {'lokasi': lokasi}));

  Future<void> aturStokMinimum({required int lokasiId, required int produkId, required String jumlahDasar}) =>
      _api.put('/stok-minimum', data: {'lokasi_id': lokasiId, 'produk_id': produkId, 'jumlah_dasar': jumlahDasar});
}
