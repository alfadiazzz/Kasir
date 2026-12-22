import 'tahap3.dart';

/// Model Tahap 6 (stok opname). Jumlah = string desimal dari server, satuan dasar.
Map<String, dynamic> _peta(Object? o) => (o as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _daftar(Object? o) => ((o as List?) ?? const []).map(_peta).toList();

/// Hitungan fisik satu tanggal kedaluwarsa. null = belum diisi.
class HitunganTanggal {
  const HitunganTanggal({this.kedaluwarsa, this.baik, this.rusak});

  factory HitunganTanggal.dariJson(Map<String, dynamic> j) =>
      HitunganTanggal(kedaluwarsa: j['tgl_kedaluwarsa'] as String?, baik: j['baik'] as String?, rusak: j['rusak'] as String?);

  final String? kedaluwarsa;
  final String? baik;
  final String? rusak;

  Map<String, dynamic> keJson() => {'tgl_kedaluwarsa': kedaluwarsa, 'baik': ?baik, 'rusak': ?rusak};
}

class BarangDihitung {
  const BarangDihitung({required this.produkId, required this.nama, required this.satuanDasar, required this.oleh, required this.tanggal});

  factory BarangDihitung.dariJson(Map<String, dynamic> j) => BarangDihitung(
        produkId: j['produk_id'] as int,
        nama: j['nama'] as String,
        satuanDasar: (j['satuan_dasar'] as String?) ?? '',
        oleh: j['oleh'] as String,
        tanggal: _daftar(j['tanggal']).map(HitunganTanggal.dariJson).toList(),
      );

  final int produkId;
  final String nama;
  final String satuanDasar;
  final String oleh;
  final List<HitunganTanggal> tanggal;
}

/// Keadaan sesi opname. Server tidak mengirim stok tercatat di sini (rencana Tahap 6 B1).
class SesiOpname {
  const SesiOpname({
    required this.id,
    required this.nomor,
    required this.cakupan,
    required this.status,
    required this.putaran,
    required this.dihitung,
    this.kategori,
    this.total,
    this.hitungUlang = 0,
    this.catatanPusat,
    this.dimulaiOleh = '-',
    this.terakhir = const [],
  });

  factory SesiOpname.dariJson(Map<String, dynamic> j) => SesiOpname(
        id: j['id'] as int,
        nomor: j['nomor'] as String,
        cakupan: j['cakupan'] as String,
        kategori: j['kategori'] as String?,
        status: j['status'] as String,
        putaran: j['putaran'] as int,
        dihitung: j['dihitung'] as int,
        total: j['total'] as int?,
        hitungUlang: j['hitung_ulang'] as int,
        catatanPusat: j['catatan_pusat'] as String?,
        dimulaiOleh: j['dimulai_oleh'] as String,
        terakhir: _daftar(j['terakhir']).map(BarangDihitung.dariJson).toList(),
      );

  final int id;
  final String nomor;

  /// semua | kategori | pilihan
  final String cakupan;
  final String? kategori;

  /// berjalan | ditutup | menunggu | selesai | batal
  final String status;

  /// > 1 = pusat mengembalikan barang untuk dihitung ulang.
  final int putaran;
  final int dihitung;

  /// null untuk "Barang pilihan".
  final int? total;
  final int hitungUlang;
  final String? catatanPusat;
  final String dimulaiOleh;
  final List<BarangDihitung> terakhir;
}

/// Tanggal yang sudah tercatat di sistem, tanpa jumlahnya.
class TanggalTercatat {
  const TanggalTercatat({this.kedaluwarsa, this.adaBaik = false, this.adaRusak = false});

  factory TanggalTercatat.dariJson(Map<String, dynamic> j) =>
      TanggalTercatat(kedaluwarsa: j['tgl_kedaluwarsa'] as String?, adaBaik: j['ada_baik'] as bool, adaRusak: j['ada_rusak'] as bool);

  final String? kedaluwarsa;
  final bool adaBaik;
  final bool adaRusak;
}

class BarangOpname {
  const BarangOpname({required this.produkId, required this.nama, required this.punyaKedaluwarsa, required this.penanda, required this.satuan, required this.tanggal, this.hitunganLama, this.dihitungOleh});

  factory BarangOpname.dariJson(Map<String, dynamic> j) => BarangOpname(
        produkId: j['produk_id'] as int,
        nama: j['nama'] as String,
        punyaKedaluwarsa: j['punya_kedaluwarsa'] as bool,
        penanda: j['penanda'] as int,
        satuan: _daftar(j['satuan']).map(SatuanGudang.dariJson).toList(),
        tanggal: _daftar(j['tanggal']).map(TanggalTercatat.dariJson).toList(),
        hitunganLama: j['hitungan'] == null ? null : _daftar(_peta(j['hitungan'])['tanggal']).map(HitunganTanggal.dariJson).toList(),
        dihitungOleh: j['hitungan'] == null ? null : _peta(j['hitungan'])['oleh'] as String,
      );

  final int produkId;
  final String nama;
  final bool punyaKedaluwarsa;

  /// Dikirim kembali saat menyimpan; server menolak kalau stok berubah sejak barang di-scan.
  final int penanda;
  final List<SatuanGudang> satuan;
  final List<TanggalTercatat> tanggal;
  final List<HitunganTanggal>? hitunganLama;
  final String? dihitungOleh;

  SatuanGudang get satuanDasar => satuan.firstWhere((s) => s.faktor == '1.000' || s.faktor == '1', orElse: () => satuan.first);
}

class BarangBelum {
  const BarangBelum({required this.produkId, required this.nama, required this.penanda});

  factory BarangBelum.dariJson(Map<String, dynamic> j) => BarangBelum(produkId: j['produk_id'] as int, nama: j['nama'] as String, penanda: j['penanda'] as int);

  final int produkId;
  final String nama;
  final int penanda;
}

class SelisihTanggal {
  SelisihTanggal({required this.id, required this.kondisi, required this.sistem, required this.fisik, required this.selisih, this.kedaluwarsa, this.alasan, this.catatan});

  factory SelisihTanggal.dariJson(Map<String, dynamic> j) => SelisihTanggal(
        id: j['id'] as int,
        kedaluwarsa: j['tgl_kedaluwarsa'] as String?,
        kondisi: j['kondisi'] as String,
        sistem: j['sistem'] as String,
        fisik: j['fisik'] as String,
        selisih: j['selisih'] as String,
        alasan: j['alasan'] as String?,
        catatan: j['catatan'] as String?,
      );

  final int id;
  final String? kedaluwarsa;
  final String kondisi;
  final String sistem;
  final String fisik;
  final String selisih;
  String? alasan;
  String? catatan;

  bool get kurang => selisih.startsWith('-');

  static const labelAlasan = {'hilang': 'Hilang', 'rusak': 'Rusak', 'salah_hitung': 'Salah hitung sebelumnya', 'dimusnahkan': 'Dimusnahkan', 'lainnya': 'Lainnya'};

  /// Alasan yang masuk akal untuk baris ini (server memeriksa aturan yang sama).
  List<String> alasanBoleh(DateTime hariIni) {
    final lewat = kedaluwarsa != null && DateTime.parse(kedaluwarsa!).isBefore(DateTime(hariIni.year, hariIni.month, hariIni.day));
    return [
      if (kurang) 'hilang',
      'rusak',
      'salah_hitung',
      if (kurang && (kondisi == 'rusak' || lewat)) 'dimusnahkan',
      'lainnya',
    ];
  }
}

class BarangSelisih {
  const BarangSelisih({required this.produkId, required this.nama, required this.satuanDasar, required this.oleh, required this.selisih, this.nilai});

  factory BarangSelisih.dariJson(Map<String, dynamic> j) => BarangSelisih(
        produkId: j['produk_id'] as int,
        nama: j['nama'] as String,
        satuanDasar: (j['satuan_dasar'] as String?) ?? '',
        oleh: j['oleh'] as String,
        selisih: _daftar(j['selisih']).map(SelisihTanggal.dariJson).toList(),
        nilai: j['nilai'] as int?,
      );

  final int produkId;
  final String nama;
  final String satuanDasar;
  final String oleh;
  final List<SelisihTanggal> selisih;

  /// Rupiah, hanya di Manajemen. null = staf, atau harganya belum ada.
  final int? nilai;
}

class RingkasanSelisih {
  const RingkasanSelisih({required this.nomor, required this.status, required this.dihitung, required this.barang, this.nilai, this.dasarNilai});

  factory RingkasanSelisih.dariJson(Map<String, dynamic> j) => RingkasanSelisih(
        nomor: j['nomor'] as String,
        status: j['status'] as String,
        dihitung: j['dihitung'] as int,
        barang: _daftar(j['barang']).map(BarangSelisih.dariJson).toList(),
        nilai: j['nilai'] as int?,
        dasarNilai: j['dasar_nilai'] as String?,
      );

  final String nomor;
  final String status;
  final int dihitung;
  final List<BarangSelisih> barang;
  final int? nilai;

  /// "harga modal" (Owner) atau "harga eceran" (Admin).
  final String? dasarNilai;
}
