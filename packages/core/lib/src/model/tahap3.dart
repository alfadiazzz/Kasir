import '../format/format.dart';
import '../komponen/pda.dart' show Mili;

/// Model Tahap 3 (gudang). Jumlah = string desimal dari server ("12.000"), satuan dasar kecuali disebut lain.
Map<String, dynamic> _peta(Object? o) => (o as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _daftar(Object? o) => ((o as List?) ?? const []).map(_peta).toList();

class Supplier {
  const Supplier({required this.id, required this.nama, this.telepon, this.alamat, this.aktif = true});

  factory Supplier.dariJson(Map<String, dynamic> j) =>
      Supplier(id: j['id'] as int, nama: j['nama'] as String, telepon: j['telepon'] as String?, alamat: j['alamat'] as String?, aktif: (j['aktif'] as bool?) ?? true);

  final int id;
  final String nama;
  final String? telepon;
  final String? alamat;
  final bool aktif;
}

/// Satuan produk hasil scan barcode (`GET /barcode/{kode}`), cukup untuk layar gudang.
class SatuanGudang {
  const SatuanGudang({required this.id, required this.nama, required this.faktor, this.barcode});

  factory SatuanGudang.dariJson(Map<String, dynamic> j) =>
      SatuanGudang(id: j['id'] as int, nama: j['nama'] as String, faktor: j['faktor'].toString(), barcode: j['barcode'] as String?);

  final int id;
  final String nama;
  final String faktor;
  final String? barcode;
}

class ProdukGudang {
  const ProdukGudang({required this.id, required this.nama, required this.status, required this.punyaKedaluwarsa, required this.satuan});

  factory ProdukGudang.dariJson(Map<String, dynamic> j) => ProdukGudang(
        id: j['id'] as int,
        nama: j['nama'] as String,
        status: (j['status'] as String?) ?? 'aktif',
        punyaKedaluwarsa: (j['punya_kedaluwarsa'] as bool?) ?? true,
        satuan: _daftar(j['satuan']).map(SatuanGudang.dariJson).toList(),
      );

  final int id;
  final String nama;
  final String status;
  final bool punyaKedaluwarsa;
  final List<SatuanGudang> satuan;

  SatuanGudang get satuanDasar => satuan.firstWhere((s) => s.faktor == '1.000' || s.faktor == '1', orElse: () => satuan.first);
}

/// Barcode → produk + satuan yang dipindai.
class HasilScan {
  const HasilScan(this.produk, this.satuan);

  factory HasilScan.dariJson(Map<String, dynamic> j) {
    final p = ProdukGudang.dariJson(_peta(j['produk']));
    final id = _peta(j['satuan'])['id'] as int;
    return HasilScan(p, p.satuan.firstWhere((s) => s.id == id, orElse: () => SatuanGudang.dariJson(_peta(j['satuan']))));
  }

  final ProdukGudang produk;
  final SatuanGudang satuan;
}

class BatchKiriman {
  const BatchKiriman({required this.jumlah, this.kedaluwarsa});

  final String jumlah;
  final String? kedaluwarsa;
}

class BarisSuratJalan {
  const BarisSuratJalan({
    required this.produkId,
    required this.nama,
    required this.satuanId,
    required this.satuan,
    required this.faktor,
    required this.satuanDasar,
    required this.dikirim,
    this.rencana,
    this.diterima,
    this.rusak = '0.000',
    this.selisih,
    this.alasan,
    this.batch = const [],
  });

  factory BarisSuratJalan.dariJson(Map<String, dynamic> j) => BarisSuratJalan(
        produkId: j['produk_id'] as int,
        nama: j['nama'] as String,
        satuanId: j['satuan_produk_id'] as int,
        satuan: j['satuan'] as String,
        faktor: j['faktor'].toString(),
        satuanDasar: (j['satuan_dasar'] as String?) ?? j['satuan'] as String,
        rencana: j['jumlah_rencana'] as String?,
        dikirim: j['dikirim_dasar'].toString(),
        diterima: j['diterima_dasar'] as String?,
        rusak: (j['rusak_dasar'] as String?) ?? '0.000',
        selisih: j['selisih_dasar'] as String?,
        alasan: j['alasan_selisih'] as String?,
        batch: _daftar(j['batch']).map((b) => BatchKiriman(jumlah: b['jumlah_dasar'].toString(), kedaluwarsa: b['tgl_kedaluwarsa'] as String?)).toList(),
      );

  final int produkId;
  final String nama;
  final int satuanId;
  final String satuan;
  final String faktor;
  final String satuanDasar;

  /// Jumlah rencana dalam [satuan] (dari draf).
  final String? rencana;
  final String dikirim;
  final String? diterima;
  final String rusak;
  final String? selisih;
  final String? alasan;
  final List<BatchKiriman> batch;
}

class LokasiRingkas {
  const LokasiRingkas(this.id, this.kode, this.nama);

  factory LokasiRingkas.dariJson(Map<String, dynamic> j) => LokasiRingkas(j['id'] as int, (j['kode'] as String?) ?? '', j['nama'] as String);

  final int id;
  final String kode;
  final String nama;
}

class SuratJalan {
  const SuratJalan({
    required this.id,
    required this.nomor,
    required this.arah,
    required this.status,
    required this.asal,
    required this.tujuan,
    this.catatan,
    this.adaSelisih = false,
    this.selisihDicek = false,
    this.jumlahBaris,
    this.dibuatPada,
    this.dikirimPada,
    this.diterimaPada,
    this.baris = const [],
  });

  factory SuratJalan.dariJson(Map<String, dynamic> j) => SuratJalan(
        id: j['id'] as int,
        nomor: j['nomor'] as String,
        arah: j['arah'] as String,
        status: j['status'] as String,
        asal: LokasiRingkas.dariJson(_peta(j['asal'])),
        tujuan: LokasiRingkas.dariJson(_peta(j['tujuan'])),
        catatan: j['catatan'] as String?,
        adaSelisih: (j['ada_selisih'] as bool?) ?? false,
        selisihDicek: (j['selisih_dicek'] as bool?) ?? false,
        jumlahBaris: j['jumlah_baris'] as int?,
        dibuatPada: j['dibuat_pada'] as String?,
        dikirimPada: j['dikirim_pada'] as String?,
        diterimaPada: j['diterima_pada'] as String?,
        baris: _daftar(j['baris']).map(BarisSuratJalan.dariJson).toList(),
      );

  final int id;
  final String nomor;
  final String arah;
  final String status;
  final LokasiRingkas asal;
  final LokasiRingkas tujuan;
  final String? catatan;
  final bool adaSelisih;
  final bool selisihDicek;
  final int? jumlahBaris;
  final String? dibuatPada;
  final String? dikirimPada;
  final String? diterimaPada;
  final List<BarisSuratJalan> baris;

  String get labelStatus => switch (status) {
        'draf' => 'Draf',
        'dikirim' => 'Dalam perjalanan',
        'diterima' => 'Diterima',
        'batal' => 'Batal',
        _ => status,
      };
}

class BarisPermintaan {
  const BarisPermintaan({
    required this.nama,
    required this.satuan,
    required this.jumlah,
    this.id = 0,
    this.produkId = 0,
    this.jumlahDisetujui,
    this.faktor = '1',
    this.satuanDasar,
    this.stokCabang,
    this.sisaPusat,
  });

  factory BarisPermintaan.dariJson(Map<String, dynamic> j) => BarisPermintaan(
        id: (j['id'] as int?) ?? 0,
        produkId: (j['produk_id'] as int?) ?? 0,
        nama: j['nama'] as String,
        satuan: j['satuan'] as String,
        jumlah: j['jumlah'].toString(),
        jumlahDisetujui: j['jumlah_disetujui']?.toString(),
        faktor: (j['faktor'] ?? '1').toString(),
        satuanDasar: j['satuan_dasar'] as String?,
        stokCabang: j['stok_cabang']?.toString(),
        sisaPusat: j['sisa_pusat']?.toString(),
      );

  final int id;
  final int produkId;

  final String nama;
  final String satuan;
  final String jumlah;

  /// null = belum diputuskan, 0 = tidak diberikan.
  final String? jumlahDisetujui;
  final String faktor;
  final String? satuanDasar;

  /// Satuan dasar, hanya di detail untuk yang memutuskan. [sisaPusat] = stok pusat dikurangi jatah cabang.
  final String? stokCabang;
  final String? sisaPusat;

  /// "Urea 10 sak", atau "Urea diminta 10, disetujui 6 sak" kalau jumlahnya diubah.
  String get ringkas {
    final d = jumlahDisetujui;
    final diminta = FormatTani.jumlah(jumlah);
    if (d == null || Mili.dari(d) == Mili.dari(jumlah)) return '$nama $diminta $satuan';
    if (Mili.dari(d) == 0) return '$nama diminta $diminta $satuan, tidak diberikan';
    return '$nama diminta $diminta, disetujui ${FormatTani.jumlah(d)} $satuan';
  }
}

class PermintaanBarang {
  const PermintaanBarang({required this.id, required this.lokasi, required this.status, required this.dibuatOleh, this.catatan, this.alasanTolak, this.dibuatPada, this.suratJalanId, this.catatanGudang, this.diputuskanOleh, this.diputuskanPada, this.bisaDikembalikan = false, this.baris = const []});

  factory PermintaanBarang.dariJson(Map<String, dynamic> j) => PermintaanBarang(
        id: j['id'] as int,
        lokasi: LokasiRingkas.dariJson(_peta(j['lokasi'])),
        status: j['status'] as String,
        dibuatOleh: (j['dibuat_oleh'] as String?) ?? '',
        catatan: j['catatan'] as String?,
        alasanTolak: j['alasan_tolak'] as String?,
        dibuatPada: j['dibuat_pada'] as String?,
        suratJalanId: j['surat_jalan_id'] as int?,
        catatanGudang: j['catatan_gudang'] as String?,
        diputuskanOleh: j['diputuskan_oleh'] as String?,
        diputuskanPada: j['diputuskan_pada'] as String?,
        bisaDikembalikan: (j['bisa_dikembalikan'] as bool?) ?? false,
        baris: _daftar(j['baris']).map(BarisPermintaan.dariJson).toList(),
      );

  final int id;
  final LokasiRingkas lokasi;
  final String status;
  final String dibuatOleh;
  final String? catatan;
  final String? alasanTolak;
  final String? dibuatPada;
  final int? suratJalanId;
  /// Alasan gudang (atau Toko Pusat) mengembalikan permintaan yang sudah disetujui.
  final String? catatanGudang;

  /// null pada permintaan `disetujui` = otomatis, karena Toko Pusat belum aktif.
  final String? diputuskanOleh;
  final String? diputuskanPada;
  final bool bisaDikembalikan;
  final List<BarisPermintaan> baris;
}

class BarisPenerimaan {
  const BarisPenerimaan({required this.nama, required this.satuan, required this.jumlah, this.kedaluwarsa, this.hargaBeli});

  final String nama;
  final String satuan;
  final String jumlah;
  final String? kedaluwarsa;

  /// Hanya terisi untuk Owner (B1).
  final int? hargaBeli;
}

class Penerimaan {
  const Penerimaan({
    required this.id,
    required this.nomor,
    required this.supplier,
    required this.noFaktur,
    required this.status,
    this.dibuatOleh,
    this.dibuatPada,
    this.alasanBatal,
    this.hargaBeliBelumLengkap = false,
    this.baris = const [],
  });

  factory Penerimaan.dariJson(Map<String, dynamic> j) => Penerimaan(
        id: j['id'] as int,
        nomor: j['nomor'] as String,
        supplier: j['supplier'] is Map ? _peta(j['supplier'])['nama'] as String : '',
        noFaktur: j['no_faktur'] as String,
        status: j['status'] as String,
        dibuatOleh: j['dibuat_oleh'] as String?,
        dibuatPada: j['dibuat_pada'] as String?,
        alasanBatal: j['alasan_batal'] as String?,
        hargaBeliBelumLengkap: (j['harga_beli_belum_lengkap'] as bool?) ?? false,
        baris: _daftar(j['baris'])
            .map((b) => BarisPenerimaan(
                  nama: b['nama'] as String,
                  satuan: b['satuan'] as String,
                  jumlah: b['jumlah'].toString(),
                  kedaluwarsa: b['tgl_kedaluwarsa'] as String?,
                  hargaBeli: b['harga_beli_satuan'] as int?,
                ))
            .toList(),
      );

  final int id;
  final String nomor;
  final String supplier;
  final String noFaktur;
  final String status;
  final String? dibuatOleh;
  final String? dibuatPada;
  final String? alasanBatal;
  final bool hargaBeliBelumLengkap;
  final List<BarisPenerimaan> baris;
}

/// Baris daftar hampir ED / stok menipis.
class InfoStok {
  const InfoStok({required this.produkId, required this.nama, required this.satuanDasar, required this.jumlah, required this.status, this.kedaluwarsa, this.sisaHari, this.minimum});

  factory InfoStok.dariJson(Map<String, dynamic> j) => InfoStok(
        produkId: j['produk_id'] as int,
        nama: j['nama'] as String,
        satuanDasar: (j['satuan_dasar'] as String?) ?? '',
        jumlah: j['jumlah'] as String?,
        status: j['status'] as String,
        kedaluwarsa: j['tgl_kedaluwarsa'] as String?,
        sisaHari: j['sisa_hari'] as int?,
        minimum: j['minimum'] as String?,
      );

  final int produkId;
  final String nama;
  final String satuanDasar;

  /// Kosong selama lokasi ini diopname.
  final String? jumlah;

  /// hampir | lewat (ED), menipis | habis (minimum).
  final String status;
  final String? kedaluwarsa;
  final int? sisaHari;
  final String? minimum;
}

class RingkasanGudang {
  const RingkasanGudang({this.suratJalanMasuk = 0, this.returMasuk = 0, this.drafKirim = 0, this.permintaanMenunggu = 0, this.hampirEd = 0, this.menipis = 0, this.opnameUlang = 0});

  factory RingkasanGudang.dariJson(Map<String, dynamic> j) => RingkasanGudang(
        suratJalanMasuk: (j['surat_jalan_masuk'] as int?) ?? 0,
        returMasuk: (j['retur_masuk'] as int?) ?? 0,
        drafKirim: (j['draf_kirim'] as int?) ?? 0,
        permintaanMenunggu: (j['permintaan_menunggu'] as int?) ?? 0,
        hampirEd: (j['hampir_ed'] as int?) ?? 0,
        menipis: (j['menipis'] as int?) ?? 0,
        opnameUlang: (j['opname_ulang'] as int?) ?? 0,
      );

  final int suratJalanMasuk;
  final int returMasuk;
  final int drafKirim;
  final int permintaanMenunggu;
  final int hampirEd;
  final int menipis;

  /// Barang opname yang dikembalikan pusat untuk dihitung ulang.
  final int opnameUlang;
}
