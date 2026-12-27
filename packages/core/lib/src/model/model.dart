/// Model ringan dari respons API `/api/v1`. Nama kolom mengikuti server.
class Lokasi {
  const Lokasi({required this.id, required this.kode, required this.nama, required this.jenis, this.alamat, this.aktif = true, this.namaToko});

  factory Lokasi.dariJson(Map<String, dynamic> j) => Lokasi(
        id: j['id'] as int,
        kode: j['kode'] as String,
        nama: j['nama'] as String,
        jenis: j['jenis'] as String,
        alamat: j['alamat'] as String?,
        aktif: (j['aktif'] as bool?) ?? true,
        namaToko: j['nama_toko'] as String?,
      );

  final int id;
  final String kode;
  final String nama;
  final String jenis;
  final String? alamat;
  final bool aktif;

  /// Nama toko untuk penjualan di gudang pusat (Toko Pusat); null di cabang.
  final String? namaToko;

  bool get adalahPusat => jenis == 'pusat';
  String get namaPenjualan => namaToko ?? nama;
}

class Pengguna {
  const Pengguna({required this.id, required this.nama, required this.peran, required this.peranLabel, this.lokasi, this.aktif = true, this.pin});

  factory Pengguna.dariJson(Map<String, dynamic> j) => Pengguna(
        id: j['id'] as int,
        nama: j['nama'] as String,
        peran: j['peran'] as String,
        peranLabel: (j['peran_label'] as String?) ?? j['peran'] as String,
        lokasi: j['lokasi'] is Map ? Lokasi.dariJson((j['lokasi'] as Map).cast<String, dynamic>()) : null,
        aktif: (j['aktif'] as bool?) ?? true,
        pin: j['pin'] as String?,
      );

  final int id;
  final String nama;
  final String peran;
  final String peranLabel;
  final Lokasi? lokasi;
  final bool aktif;

  /// PIN polos hanya ada sesaat setelah akun dibuat / PIN di-reset.
  final String? pin;

  bool get adalahOwner => peran == 'owner';
}

class InfoPerangkat {
  const InfoPerangkat({required this.id, required this.nama, required this.jenis, this.lokasi});

  factory InfoPerangkat.dariJson(Map<String, dynamic> j) => InfoPerangkat(
        id: j['id'] as int,
        nama: j['nama'] as String,
        jenis: j['jenis'] as String,
        lokasi: j['lokasi'] is Map ? Lokasi.dariJson((j['lokasi'] as Map).cast<String, dynamic>()) : null,
      );

  final int id;
  final String nama;
  final String jenis;
  final Lokasi? lokasi;
}
