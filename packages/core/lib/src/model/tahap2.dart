import '../komponen/pda.dart' show Mili;
import 'model.dart';

/// Model Tahap 2 (kasir jualan). Uang = int Rupiah; jumlah = string desimal dari server ("12.500").
Map<String, dynamic> _peta(Object? o) => (o as Map).cast<String, dynamic>();
List<Map<String, dynamic>> _daftar(Object? o) => ((o as List?) ?? const []).map(_peta).toList();

class Pelanggan {
  const Pelanggan({
    required this.id,
    required this.nama,
    this.noHp,
    this.alamat,
    this.tingkat = 'eceran',
    this.catatan,
    this.aktif = true,
    this.batasBon = 0,
    this.sisaBon = 0,
    this.saldoPoin = 0,
  });

  factory Pelanggan.dariJson(Map<String, dynamic> j) => Pelanggan(
        id: j['id'] as int,
        nama: j['nama'] as String,
        noHp: j['no_hp'] as String?,
        alamat: j['alamat'] as String?,
        tingkat: (j['tingkat'] as String?) ?? 'eceran',
        catatan: j['catatan'] as String?,
        aktif: (j['aktif'] as bool?) ?? true,
        batasBon: (j['batas_bon'] as num?)?.toInt() ?? 0,
        sisaBon: (j['sisa_bon'] as num?)?.toInt() ?? 0,
        saldoPoin: (j['saldo_poin'] as num?)?.toInt() ?? 0,
      );

  /// Tahap 4. `sisaBon` = total bon belum lunas di semua cabang.
  final int batasBon;
  final int sisaBon;
  final int saldoPoin;

  bool get lewatBatas => sisaBon > batasBon;

  final int id;
  final String nama;
  final String? noHp;
  final String? alamat;
  final String tingkat;
  final String? catatan;
  final bool aktif;
}

class Rekening {
  const Rekening({required this.id, required this.bank, required this.nomor, required this.atasNama, this.aktif = true});

  factory Rekening.dariJson(Map<String, dynamic> j) => Rekening(
        id: j['id'] as int,
        bank: j['bank'] as String,
        nomor: j['nomor'] as String,
        atasNama: j['atas_nama'] as String,
        aktif: (j['aktif'] as bool?) ?? true,
      );

  final int id;
  final String bank;
  final String nomor;
  final String atasNama;
  final bool aktif;
}

class SesiKas {
  const SesiKas({
    required this.id,
    required this.tanggal,
    required this.status,
    required this.modalAwal,
    this.uangDihitung,
    this.uangSeharusnya,
    this.selisih,
    this.selisihBesar = false,
    this.tunai,
    this.transfer,
    this.jumlahTransaksi,
    this.pengeluaran,
    this.lokasi,
    this.namaPerangkat,
    this.pelunasanTunai,
    this.pelunasanTransfer,
    this.returTunai,
    this.returTransfer,
  });

  factory SesiKas.dariJson(Map<String, dynamic> j) => SesiKas(
        id: j['id'] as int,
        tanggal: j['tanggal'] as String,
        status: j['status'] as String,
        modalAwal: j['modal_awal'] as int,
        uangDihitung: j['uang_dihitung'] as int?,
        uangSeharusnya: j['uang_seharusnya'] as int?,
        selisih: j['selisih'] as int?,
        selisihBesar: (j['selisih_besar'] as bool?) ?? false,
        tunai: j['tunai'] as int?,
        transfer: j['transfer'] as int?,
        jumlahTransaksi: j['jumlah_transaksi'] as int?,
        pengeluaran: j['pengeluaran'] as int?,
        lokasi: j['lokasi'] is Map ? Lokasi.dariJson(_peta(j['lokasi'])) : null,
        namaPerangkat: j['perangkat'] is Map ? _peta(j['perangkat'])['nama'] as String? : null,
        pelunasanTunai: j['pelunasan_tunai'] as int?,
        pelunasanTransfer: j['pelunasan_transfer'] as int?,
        returTunai: j['retur_tunai'] as int?,
        returTransfer: j['retur_transfer'] as int?,
      );

  final int id;
  final String tanggal;
  final String status;
  final int modalAwal;
  final int? uangDihitung;
  final int? uangSeharusnya;
  final int? selisih;
  final bool selisihBesar;

  /// Hanya ada pada respons ringkasan.
  final int? tunai;
  final int? transfer;
  final int? jumlahTransaksi;
  final int? pengeluaran;
  final Lokasi? lokasi;
  final String? namaPerangkat;
  final int? pelunasanTunai;
  final int? pelunasanTransfer;
  final int? returTunai;
  final int? returTransfer;

  bool get terbuka => status == 'buka';
}

class KasAktif {
  const KasAktif({this.aktif, this.belumDitutup});

  /// Sesi kas hari ini yang masih terbuka (null = belum buka kas).
  final SesiKas? aktif;

  /// Sesi hari sebelumnya yang lupa ditutup (menghalangi buka kas baru).
  final SesiKas? belumDitutup;
}

class BarisTransaksi {
  const BarisTransaksi({required this.id, required this.namaProduk, required this.namaSatuan, required this.jumlah, required this.hargaSatuan, required this.subtotal, this.sumberHarga});

  factory BarisTransaksi.dariJson(Map<String, dynamic> j) => BarisTransaksi(
        id: j['id'] as int,
        namaProduk: j['nama_produk'] as String,
        namaSatuan: j['nama_satuan'] as String,
        jumlah: j['jumlah'].toString(),
        hargaSatuan: j['harga_satuan'] as int,
        subtotal: j['subtotal'] as int,
        sumberHarga: j['sumber_harga'] as String?,
      );

  final int id;
  final String namaProduk;
  final String namaSatuan;
  final String jumlah;
  final int hargaSatuan;
  final int subtotal;
  final String? sumberHarga;
}

class PembayaranTransaksi {
  const PembayaranTransaksi({required this.metode, required this.jumlah, this.uangDiterima, this.bank, this.nomorRekening, this.atasNama, this.referensi});

  factory PembayaranTransaksi.dariJson(Map<String, dynamic> j) {
    final r = j['rekening'] is Map ? _peta(j['rekening']) : null;
    return PembayaranTransaksi(
      metode: j['metode'] as String,
      jumlah: j['jumlah'] as int,
      uangDiterima: j['uang_diterima'] as int?,
      bank: r?['bank'] as String?,
      nomorRekening: r?['nomor'] as String?,
      atasNama: r?['atas_nama'] as String?,
      referensi: j['referensi'] as String?,
    );
  }

  final String metode;
  final int jumlah;
  final int? uangDiterima;
  final String? bank;
  final String? nomorRekening;
  final String? atasNama;
  final String? referensi;
}

class Transaksi {
  const Transaksi({
    required this.id,
    required this.nomor,
    required this.dibuatPada,
    required this.status,
    required this.tingkat,
    required this.jumlahItem,
    required this.total,
    required this.dibayar,
    required this.kembalian,
    required this.cetakUlang,
    required this.namaKasir,
    required this.namaLokasi,
    required this.baris,
    required this.pembayaran,
    this.pelanggan,
    this.alasanBatal,
    this.bon = 0,
    this.bonSisa = 0,
    this.poin = 0,
    this.sisaBonPelanggan,
  });

  factory Transaksi.dariJson(Map<String, dynamic> j) => Transaksi(
        id: j['id'] as int,
        nomor: j['nomor'] as String,
        dibuatPada: DateTime.parse(j['dibuat_pada'] as String),
        status: j['status'] as String,
        tingkat: j['tingkat'] as String,
        jumlahItem: j['jumlah_item'] as int,
        total: j['total'] as int,
        dibayar: j['dibayar'] as int,
        kembalian: j['kembalian'] as int,
        cetakUlang: (j['cetak_ulang'] as num?)?.toInt() ?? 0,
        namaKasir: _peta(j['kasir'])['nama'] as String,
        namaLokasi: _peta(j['lokasi'])['nama'] as String,
        pelanggan: j['pelanggan'] is Map ? Pelanggan.dariJson(_peta(j['pelanggan'])) : null,
        alasanBatal: j['alasan_batal'] as String?,
        baris: _daftar(j['baris']).map(BarisTransaksi.dariJson).toList(),
        pembayaran: _daftar(j['pembayaran']).map(PembayaranTransaksi.dariJson).toList(),
        bon: (j['bon'] as num?)?.toInt() ?? 0,
        bonSisa: (j['bon_sisa'] as num?)?.toInt() ?? 0,
        poin: (j['poin'] as num?)?.toInt() ?? 0,
        sisaBonPelanggan: (j['sisa_bon_pelanggan'] as num?)?.toInt(),
      );

  /// Tahap 4: bon saat dibuat, sisa bon transaksi ini, poin yang didapat transaksi ini.
  final int bon;
  final int bonSisa;
  final int poin;

  /// Sisa bon pelanggan di semua cabang (hanya pada respons simpan/detail).
  final int? sisaBonPelanggan;

  final int id;
  final String nomor;
  final DateTime dibuatPada;
  final String status;
  final String tingkat;
  final int jumlahItem;
  final int total;
  final int dibayar;
  final int kembalian;
  final int cetakUlang;
  final String namaKasir;
  final String namaLokasi;
  final Pelanggan? pelanggan;
  final String? alasanBatal;
  final List<BarisTransaksi> baris;
  final List<PembayaranTransaksi> pembayaran;

  bool get dibatalkan => status == 'batal';
}

/// Hasil `POST /transaksi`: transaksi tersimpan + stok terbaru produk yang tersentuh (produk_id → stok).
class HasilKirimTransaksi {
  const HasilKirimTransaksi(this.transaksi, this.stokTerbaru);

  final Transaksi transaksi;
  final Map<String, String> stokTerbaru;
}

class TokenOtorisasi {
  const TokenOtorisasi({required this.token, required this.aksi, required this.kedaluwarsa, required this.namaPemberi});

  factory TokenOtorisasi.dariJson(Map<String, dynamic> j) => TokenOtorisasi(
        token: j['token'] as String,
        aksi: j['aksi'] as String,
        kedaluwarsa: DateTime.parse(j['kedaluwarsa'] as String),
        namaPemberi: _peta(j['oleh'])['nama'] as String,
      );

  final String token;
  final String aksi;
  final DateTime kedaluwarsa;
  final String namaPemberi;
}

class Persetujuan {
  const Persetujuan({required this.id, required this.jenis, required this.status, required this.data, required this.pemohon, required this.dibuatPada, this.namaLokasi, this.catatan, this.pemutus, this.diputuskanPada});

  factory Persetujuan.dariJson(Map<String, dynamic> j) => Persetujuan(
        id: j['id'] as int,
        jenis: j['jenis'] as String,
        status: j['status'] as String,
        data: _peta(j['data']),
        pemohon: _peta(j['diminta_oleh'])['nama'] as String? ?? '-',
        namaLokasi: j['lokasi'] is Map ? _peta(j['lokasi'])['nama'] as String? : null,
        catatan: j['catatan'] as String?,
        pemutus: j['diputuskan_oleh'] is Map ? _peta(j['diputuskan_oleh'])['nama'] as String? : null,
        diputuskanPada: j['diputuskan_pada'] == null ? null : DateTime.parse(j['diputuskan_pada'] as String),
        dibuatPada: DateTime.parse(j['dibuat_pada'] as String),
      );

  final int id;
  final String jenis;
  final String status;
  final Map<String, dynamic> data;
  final String pemohon;
  final String? namaLokasi;
  final String? catatan;
  final String? pemutus;
  final DateTime? diputuskanPada;
  final DateTime dibuatPada;
}

class HargaKatalog {
  const HargaKatalog({required this.harga, required this.sumber, this.berlakuSampai});

  factory HargaKatalog.dariJson(Map<String, dynamic> j) =>
      HargaKatalog(harga: j['harga'] as int, sumber: j['sumber'] as String, berlakuSampai: j['berlaku_sampai'] as String?);

  final int harga;
  final String sumber;
  final String? berlakuSampai;

  Map<String, dynamic> keJson() => {'harga': harga, 'sumber': sumber, 'berlaku_sampai': berlakuSampai};
}

class SatuanKatalog {
  const SatuanKatalog({required this.id, required this.nama, required this.faktor, required this.adalahDasar, required this.harga, this.barcode});

  factory SatuanKatalog.dariJson(Map<String, dynamic> j) => SatuanKatalog(
        id: j['id'] as int,
        nama: j['nama'] as String,
        faktor: j['faktor'].toString(),
        adalahDasar: j['adalah_dasar'] as bool,
        barcode: j['barcode'] as String?,
        harga: _peta(j['harga']).map((k, v) => MapEntry(k, HargaKatalog.dariJson(_peta(v)))),
      );

  final int id;
  final String nama;
  final String faktor;
  final bool adalahDasar;
  final String? barcode;

  /// Kunci: eceran | langganan | grosir.
  final Map<String, HargaKatalog> harga;

  Map<String, dynamic> keJson() => {
        'id': id, 'nama': nama, 'faktor': faktor, 'adalah_dasar': adalahDasar, 'barcode': barcode,
        'harga': harga.map((k, v) => MapEntry(k, v.keJson())),
      };
}

class ProdukKatalog {
  const ProdukKatalog({
    required this.id,
    required this.kode,
    required this.nama,
    required this.dijualCurah,
    required this.punyaKedaluwarsa,
    required this.stok,
    required this.satuan,
    this.kodeInternal,
    this.merek,
    this.kategori,
    this.edTerdekat,
    this.jatahCabang = '0',
  });

  factory ProdukKatalog.dariJson(Map<String, dynamic> j) => ProdukKatalog(
        id: j['id'] as int,
        kode: j['kode'] as String,
        kodeInternal: j['kode_internal'] as String?,
        nama: j['nama'] as String,
        merek: j['merek'] as String?,
        kategori: j['kategori'] as String?,
        dijualCurah: j['dijual_curah'] as bool,
        punyaKedaluwarsa: j['punya_kedaluwarsa'] as bool,
        stok: j['stok'].toString(),
        edTerdekat: j['ed_terdekat'] as String?,
        satuan: _daftar(j['satuan']).map(SatuanKatalog.dariJson).toList(),
      );

  final int id;
  final String kode;
  final String? kodeInternal;
  final String nama;
  final String? merek;
  final String? kategori;
  final bool dijualCurah;
  final bool punyaKedaluwarsa;
  final String stok;
  final String? edTerdekat;
  final List<SatuanKatalog> satuan;

  /// Hanya di Toko Pusat: bagian [stok] yang sudah disetujui untuk cabang, tidak boleh dijual. Tidak ikut [keJson]
  /// karena server mengirimnya sebagai peta terpisah.
  final String jatahCabang;

  bool get adaJatahCabang => Mili.dari(jatahCabang) > 0;

  String get bisaDijual {
    final sisa = Mili.dari(stok) - Mili.dari(jatahCabang);
    return Mili.keServer(sisa < 0 ? 0 : sisa);
  }

  ProdukKatalog denganStok(String stokBaru) => _salin(stok: stokBaru);

  ProdukKatalog denganJatah(String jatah) => _salin(jatah: jatah);

  ProdukKatalog _salin({String? stok, String? jatah}) => ProdukKatalog(
        id: id, kode: kode, kodeInternal: kodeInternal, nama: nama, merek: merek, kategori: kategori, dijualCurah: dijualCurah,
        punyaKedaluwarsa: punyaKedaluwarsa, stok: stok ?? this.stok, edTerdekat: edTerdekat, satuan: satuan, jatahCabang: jatah ?? jatahCabang,
      );

  Map<String, dynamic> keJson() => {
        'id': id, 'kode': kode, 'kode_internal': kodeInternal, 'nama': nama, 'merek': merek, 'kategori': kategori, 'dijual_curah': dijualCurah,
        'punya_kedaluwarsa': punyaKedaluwarsa, 'stok': stok, 'ed_terdekat': edTerdekat, 'satuan': satuan.map((s) => s.keJson()).toList(),
      };
}

/// Satu halaman `GET /katalog/sinkron`. Ulangi dengan `setelah: lanjut` sampai `lanjut` null.
class HalamanKatalog {
  const HalamanKatalog({required this.waktuServer, required this.penuh, required this.jumlahProduk, required this.jumlahSatuan, required this.produk, required this.dihapus, this.lanjut, this.segarkanPada, this.jatahCabang = const {}});

  factory HalamanKatalog.dariJson(Map<String, dynamic> j) => HalamanKatalog(
        waktuServer: j['waktu_server'] as String,
        penuh: j['penuh'] as bool,
        segarkanPada: j['segarkan_pada'] as String?,
        jumlahProduk: j['jumlah_produk'] as int,
        jumlahSatuan: j['jumlah_satuan'] as int,
        lanjut: j['lanjut'] as int?,
        produk: _daftar(j['produk']).map(ProdukKatalog.dariJson).toList(),
        dihapus: ((j['dihapus'] as List?) ?? const []).map((e) => e as int).toList(),
        jatahCabang: petaJatah(j['jatah_cabang']),
      );

  /// PHP mengirim peta kosong sebagai `[]` atau `{}`.
  static Map<int, String> petaJatah(Object? j) => j is Map ? j.map((k, v) => MapEntry(int.parse(k.toString()), v.toString())) : const {};

  /// Pakai nilai halaman PERTAMA sebagai `sejak` sinkron berikutnya.
  final String waktuServer;
  final bool penuh;
  final String? segarkanPada;
  final int jumlahProduk;
  final int jumlahSatuan;
  final int? lanjut;
  final List<ProdukKatalog> produk;
  final List<int> dihapus;

  /// Halaman PERTAMA saja: peta lengkap produk_id → jatah cabang. Produk yang tidak ada di sini jatahnya 0.
  final Map<int, String> jatahCabang;
}

/// Satu batch stok di satu lokasi (dari `GET /stok`).
class BatchStokInfo {
  const BatchStokInfo({required this.lokasiId, required this.namaLokasi, required this.jumlah, required this.kondisi, this.kedaluwarsa});

  factory BatchStokInfo.dariJson(Map<String, dynamic> j) => BatchStokInfo(
        lokasiId: _peta(j['lokasi'])['id'] as int,
        namaLokasi: _peta(j['lokasi'])['nama'] as String,
        jumlah: j['jumlah'].toString(),
        kondisi: j['kondisi'] as String,
        kedaluwarsa: j['tgl_kedaluwarsa'] as String?,
      );

  final int lokasiId;
  final String namaLokasi;
  final String jumlah;
  final String kondisi;
  final String? kedaluwarsa;
}
