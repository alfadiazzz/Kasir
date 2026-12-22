import 'tahap2.dart';

/// Model Tahap 5 (beranda owner & laporan). Uang = int Rupiah; jumlah = string desimal.
Map<String, dynamic> _peta(Object? o) => (o as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _daftar(Object? o) => ((o as List?) ?? const []).map(_peta).toList();

/// Omzet satu hari beserta pembandingnya. Persen null = pembanding nol/negatif, tampil "–".
class RingkasanOmzet {
  RingkasanOmzet.dariJson(Map<String, dynamic> j)
      : tanggal = DateTime.parse(j['tanggal'] as String),
        sampaiJam = j['sampai_jam'] as String?,
        omzet = j['omzet'] as int,
        retur = j['retur'] as int,
        transaksi = j['transaksi'] as int,
        bonBaru = j['bon_baru'] as int,
        pelunasan = j['pelunasan'] as int,
        persenKemarin = _peta(j['kemarin'])['persen'] as int?,
        persenMingguLalu = _peta(j['minggu_lalu'])['persen'] as int?;

  final DateTime tanggal;

  /// "14.00" kalau harinya masih berjalan: pembandingnya juga sampai jam itu. Null = hari penuh.
  final String? sampaiJam;
  final int omzet;
  final int retur;
  final int transaksi;
  final int bonBaru;
  final int pelunasan;
  final int? persenKemarin;
  final int? persenMingguLalu;
}

class OmzetCabang {
  OmzetCabang.dariJson(Map<String, dynamic> j)
      : lokasiId = _peta(j['lokasi'])['id'] as int,
        nama = _peta(j['lokasi'])['nama'] as String,
        omzet = j['omzet'] as int,
        transaksi = j['transaksi'] as int,
        persenKemarin = j['persen_kemarin'] as int?,
        statusKas = _peta(j['kas'])['status'] as String,
        selisihKas = _peta(j['kas'])['selisih'] as int?,
        selisihBesar = _peta(j['kas'])['selisih_besar'] as bool;

  final int lokasiId;
  final String nama;
  final int omzet;
  final int transaksi;
  final int? persenKemarin;

  /// belum_buka | belum_tutup | tutup
  final String statusKas;
  final int? selisihKas;
  final bool selisihBesar;
}

class Beranda {
  Beranda.dariJson(Map<String, dynamic> j)
      : ringkasan = RingkasanOmzet.dariJson(j),
        cabang = _daftar(j['cabang']).map(OmzetCabang.dariJson).toList(),
        menunggu = j['menunggu'] as int,
        piutang = j['piutang'] as int,
        hampirEd = j['hampir_ed'] as int;

  final RingkasanOmzet ringkasan;

  /// Sudah urut dari omzet terbesar.
  final List<OmzetCabang> cabang;
  final int menunggu;
  final int piutang;
  final int hampirEd;
}

class ProdukTerlaris {
  ProdukTerlaris.dariJson(Map<String, dynamic> j)
      : nama = j['nama'] as String,
        satuan = j['satuan_dasar'] as String? ?? '',
        jumlah = j['jumlah'] as String,
        omzet = j['omzet'] as int;

  final String nama;
  final String satuan;
  final String jumlah;
  final int omzet;
}

class DetailCabang {
  DetailCabang.dariJson(Map<String, dynamic> j)
      : nama = _peta(j['lokasi'])['nama'] as String,
        ringkasan = RingkasanOmzet.dariJson(j),
        perJam = [for (final x in _daftar(j['per_jam'])) (x['jam'] as int, x['omzet'] as int)],
        metode = _peta(j['metode']).map((k, v) => MapEntry(k, v as int)),
        terlaris = _daftar(j['terlaris']).map(ProdukTerlaris.dariJson).toList(),
        kas = _daftar(j['kas']).map(SesiKas.dariJson).toList();

  final String nama;
  final RingkasanOmzet ringkasan;
  final List<(int, int)> perJam;

  /// tunai, transfer, bon.
  final Map<String, int> metode;
  final List<ProdukTerlaris> terlaris;
  final List<SesiKas> kas;
}
