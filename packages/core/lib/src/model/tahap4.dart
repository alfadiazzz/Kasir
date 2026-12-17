/// Model Tahap 4 (bon, pelunasan, retur, poin). Uang = int Rupiah; jumlah = string desimal.
Map<String, dynamic> _peta(Object? o) => (o as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _daftar(Object? o) => ((o as List?) ?? const []).map(_peta).toList();

/// Satu bon (satu transaksi) dari `GET /pelanggan/{id}/bon` atau `GET /bon`.
class BonPelanggan {
  const BonPelanggan({
    required this.id,
    required this.transaksiId,
    required this.nomorTransaksi,
    required this.tanggal,
    required this.umurHari,
    required this.namaLokasi,
    required this.jumlah,
    required this.terbayar,
    required this.berkurangRetur,
    required this.sisa,
    required this.status,
    this.pelangganId,
    this.namaPelanggan,
    this.noHp,
  });

  factory BonPelanggan.dariJson(Map<String, dynamic> j) => BonPelanggan(
        id: j['id'] as int,
        transaksiId: j['transaksi_id'] as int,
        nomorTransaksi: j['nomor_transaksi'] as String,
        tanggal: DateTime.parse(j['tanggal'] as String),
        umurHari: j['umur_hari'] as int,
        namaLokasi: _peta(j['lokasi'])['nama'] as String,
        jumlah: j['jumlah'] as int,
        terbayar: j['terbayar'] as int,
        berkurangRetur: j['berkurang_retur'] as int,
        sisa: j['sisa'] as int,
        status: j['status'] as String,
        pelangganId: j['pelanggan'] is Map ? _peta(j['pelanggan'])['id'] as int : null,
        namaPelanggan: j['pelanggan'] is Map ? _peta(j['pelanggan'])['nama'] as String : null,
        noHp: j['pelanggan'] is Map ? _peta(j['pelanggan'])['no_hp'] as String? : null,
      );

  final int id;
  final int transaksiId;
  final String nomorTransaksi;
  final DateTime tanggal;
  final int umurHari;
  final String namaLokasi;
  final int jumlah;
  final int terbayar;
  final int berkurangRetur;
  final int sisa;
  final String status;
  final int? pelangganId;
  final String? namaPelanggan;
  final String? noHp;
}

class DaftarBon {
  const DaftarBon({required this.pelangganId, required this.nama, required this.batasBon, required this.saldoPoin, required this.sisaBon, required this.bon});

  factory DaftarBon.dariJson(Map<String, dynamic> j) {
    final p = _peta(j['pelanggan']);
    return DaftarBon(
      pelangganId: p['id'] as int,
      nama: p['nama'] as String,
      batasBon: p['batas_bon'] as int,
      saldoPoin: p['saldo_poin'] as int,
      sisaBon: j['sisa_bon'] as int,
      bon: _daftar(j['bon']).map(BonPelanggan.dariJson).toList(),
    );
  }

  final int pelangganId;
  final String nama;
  final int batasBon;
  final int saldoPoin;
  final int sisaBon;
  final List<BonPelanggan> bon;
}

class AlokasiPelunasan {
  const AlokasiPelunasan({required this.nomorTransaksi, required this.tanggal, required this.jumlah, required this.sisaBon, required this.lunas});

  factory AlokasiPelunasan.dariJson(Map<String, dynamic> j) => AlokasiPelunasan(
        nomorTransaksi: j['nomor_transaksi'] as String,
        tanggal: DateTime.parse(j['tanggal'] as String),
        jumlah: j['jumlah'] as int,
        sisaBon: j['sisa_bon'] as int,
        lunas: j['lunas'] as bool,
      );

  final String nomorTransaksi;
  final DateTime tanggal;
  final int jumlah;
  final int sisaBon;
  final bool lunas;
}

class Pelunasan {
  const Pelunasan({
    required this.id,
    required this.nomor,
    required this.dibuatPada,
    required this.namaLokasi,
    required this.namaKasir,
    required this.namaPelanggan,
    required this.saldoPoin,
    required this.jumlah,
    required this.metode,
    required this.kembalian,
    required this.status,
    required this.cetakUlang,
    required this.alokasi,
    required this.sisaBonPelanggan,
    this.uangDiterima,
    this.bank,
    this.referensi,
    this.alasanBatal,
  });

  factory Pelunasan.dariJson(Map<String, dynamic> j) => Pelunasan(
        id: j['id'] as int,
        nomor: j['nomor'] as String,
        dibuatPada: DateTime.parse(j['dibuat_pada'] as String),
        namaLokasi: _peta(j['lokasi'])['nama'] as String,
        namaKasir: _peta(j['kasir'])['nama'] as String,
        namaPelanggan: _peta(j['pelanggan'])['nama'] as String,
        saldoPoin: (_peta(j['pelanggan'])['saldo_poin'] as num?)?.toInt() ?? 0,
        jumlah: j['jumlah'] as int,
        metode: j['metode'] as String,
        uangDiterima: j['uang_diterima'] as int?,
        kembalian: j['kembalian'] as int,
        bank: j['rekening'] is Map ? _peta(j['rekening'])['bank'] as String? : null,
        referensi: j['referensi'] as String?,
        status: j['status'] as String,
        alasanBatal: j['alasan_batal'] as String?,
        cetakUlang: (j['cetak_ulang'] as num?)?.toInt() ?? 0,
        alokasi: _daftar(j['alokasi']).map(AlokasiPelunasan.dariJson).toList(),
        sisaBonPelanggan: j['sisa_bon_pelanggan'] as int,
      );

  final int id;
  final String nomor;
  final DateTime dibuatPada;
  final String namaLokasi;
  final String namaKasir;
  final String namaPelanggan;
  final int saldoPoin;
  final int jumlah;
  final String metode;
  final int? uangDiterima;
  final int kembalian;
  final String? bank;
  final String? referensi;
  final String status;
  final String? alasanBatal;
  final int cetakUlang;
  final List<AlokasiPelunasan> alokasi;
  final int sisaBonPelanggan;

  bool get dibatalkan => status == 'batal';
}

/// Baris transaksi yang bisa diretur (dari `GET /retur/cari`).
class BarisBisaRetur {
  const BarisBisaRetur({required this.id, required this.namaProduk, required this.namaSatuan, required this.jumlah, required this.sudahRetur, required this.bisaRetur, required this.hargaSatuan});

  factory BarisBisaRetur.dariJson(Map<String, dynamic> j) => BarisBisaRetur(
        id: j['id'] as int,
        namaProduk: j['nama_produk'] as String,
        namaSatuan: j['nama_satuan'] as String,
        jumlah: j['jumlah'].toString(),
        sudahRetur: j['sudah_retur'].toString(),
        bisaRetur: j['bisa_retur'].toString(),
        hargaSatuan: j['harga_satuan'] as int,
      );

  final int id;
  final String namaProduk;
  final String namaSatuan;
  final String jumlah;
  final String sudahRetur;
  final String bisaRetur;
  final int hargaSatuan;
}

class CariRetur {
  const CariRetur({
    required this.transaksiId,
    required this.nomor,
    required this.dibuatPada,
    required this.namaLokasi,
    required this.baris,
    required this.pengecualian,
    required this.sisaBonTransaksi,
    this.namaPelanggan,
  });

  factory CariRetur.dariJson(Map<String, dynamic> j) {
    final t = _peta(j['transaksi']);
    return CariRetur(
      transaksiId: t['id'] as int,
      nomor: t['nomor'] as String,
      dibuatPada: DateTime.parse(t['dibuat_pada'] as String),
      namaLokasi: _peta(t['lokasi'])['nama'] as String,
      namaPelanggan: t['pelanggan'] is Map ? _peta(t['pelanggan'])['nama'] as String? : null,
      baris: _daftar(j['baris']).map(BarisBisaRetur.dariJson).toList(),
      pengecualian: ((j['pengecualian'] as List?) ?? const []).cast<String>(),
      sisaBonTransaksi: j['sisa_bon_transaksi'] as int,
    );
  }

  final int transaksiId;
  final String nomor;
  final DateTime dibuatPada;
  final String namaLokasi;
  final String? namaPelanggan;
  final List<BarisBisaRetur> baris;

  /// Syarat yang tidak terpenuhi selain nilai (lewat hari, beda cabang).
  final List<String> pengecualian;
  final int sisaBonTransaksi;
}

class BarisRetur {
  const BarisRetur({required this.namaProduk, required this.namaSatuan, required this.jumlah, required this.kondisi, required this.nilai});

  factory BarisRetur.dariJson(Map<String, dynamic> j) => BarisRetur(
        namaProduk: j['nama_produk'] as String,
        namaSatuan: j['nama_satuan'] as String,
        jumlah: j['jumlah'].toString(),
        kondisi: j['kondisi'] as String,
        nilai: j['nilai'] as int,
      );

  final String namaProduk;
  final String namaSatuan;
  final String jumlah;
  final String kondisi;
  final int nilai;
}

class Retur {
  const Retur({
    required this.id,
    required this.nomor,
    required this.dibuatPada,
    required this.nomorTransaksi,
    required this.namaLokasi,
    required this.namaKasir,
    required this.status,
    required this.nilai,
    required this.kurangiBon,
    required this.uangKembali,
    required this.metodeUang,
    required this.pengecualian,
    required this.cetakUlang,
    required this.baris,
    this.namaPelanggan,
    this.saldoPoin,
    this.referensi,
    this.alasanBatal,
  });

  factory Retur.dariJson(Map<String, dynamic> j) => Retur(
        id: j['id'] as int,
        nomor: j['nomor'] as String,
        dibuatPada: DateTime.parse(j['dibuat_pada'] as String),
        nomorTransaksi: _peta(j['transaksi'])['nomor'] as String,
        namaLokasi: _peta(j['lokasi'])['nama'] as String,
        namaKasir: _peta(j['kasir'])['nama'] as String,
        namaPelanggan: j['pelanggan'] is Map ? _peta(j['pelanggan'])['nama'] as String? : null,
        saldoPoin: j['pelanggan'] is Map ? (_peta(j['pelanggan'])['saldo_poin'] as num?)?.toInt() : null,
        status: j['status'] as String,
        nilai: j['nilai'] as int,
        kurangiBon: j['kurangi_bon'] as int,
        uangKembali: j['uang_kembali'] as int,
        metodeUang: j['metode_uang'] as String,
        referensi: j['referensi'] as String?,
        pengecualian: ((j['pengecualian'] as List?) ?? const []).cast<String>(),
        alasanBatal: j['alasan_batal'] as String?,
        cetakUlang: (j['cetak_ulang'] as num?)?.toInt() ?? 0,
        baris: _daftar(j['baris']).map(BarisRetur.dariJson).toList(),
      );

  final int id;
  final String nomor;
  final DateTime dibuatPada;
  final String nomorTransaksi;
  final String namaLokasi;
  final String namaKasir;
  final String? namaPelanggan;
  final int? saldoPoin;

  /// menunggu | disetujui | ditolak | selesai | batal
  final String status;
  final int nilai;
  final int kurangiBon;
  final int uangKembali;
  final String metodeUang;
  final String? referensi;
  final List<String> pengecualian;
  final String? alasanBatal;
  final int cetakUlang;
  final List<BarisRetur> baris;

  bool get selesai => status == 'selesai';
}

class RiwayatPoin {
  const RiwayatPoin({required this.perubahan, required this.saldoSetelah, required this.sumber, required this.nomorTransaksi, required this.dibuatPada});

  factory RiwayatPoin.dariJson(Map<String, dynamic> j) => RiwayatPoin(
        perubahan: j['perubahan'] as int,
        saldoSetelah: j['saldo_setelah'] as int,
        sumber: j['sumber'] as String,
        nomorTransaksi: j['nomor_transaksi'] as String,
        dibuatPada: DateTime.parse(j['dibuat_pada'] as String),
      );

  final int perubahan;
  final int saldoSetelah;
  final String sumber;
  final String nomorTransaksi;
  final DateTime dibuatPada;
}

/// `GET /bon/ringkasan`: total piutang dan per cabang.
class RingkasanPiutang {
  const RingkasanPiutang({required this.total, required this.perCabang});

  factory RingkasanPiutang.dariJson(Map<String, dynamic> j) => RingkasanPiutang(
        total: j['total'] as int,
        perCabang: _daftar(j['per_cabang'])
            .map((c) => (nama: _peta(c['lokasi'])['nama'] as String, lokasiId: _peta(c['lokasi'])['id'] as int, sisa: c['sisa'] as int, jumlahBon: c['jumlah_bon'] as int))
            .toList(),
      );

  final int total;
  final List<({String nama, int lokasiId, int sisa, int jumlahBon})> perCabang;
}
