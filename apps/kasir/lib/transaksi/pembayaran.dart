/// Pilihan pembayaran di dialog Bayar. Aturan sama dengan server: transfer ≤ total dan wajib dikonfirmasi,
/// tunai menutup sisanya, kembalian hanya dari tunai.
/// Bon (Tahap 4): [dp] opsional lewat tunai atau transfer, tanpa kembalian, harus < total; sisanya jadi bon.
class RencanaBayar {
  RencanaBayar({required this.total});

  final int total;
  int tunai = 0; // uang yang diterima
  int transfer = 0;
  int? rekeningId;
  bool dikonfirmasi = false;
  String? referensi;

  bool bon = false;
  int dp = 0;
  bool dpTransfer = false;

  /// Izin bon lewat batas: persetujuan Owner dari HP, atau token PIN Owner di kasir.
  int? persetujuanId;
  String? token;

  int get sisaTunai => total - transfer;
  int get kembalian => !bon && tunai > sisaTunai && sisaTunai >= 0 ? tunai - sisaTunai : 0;
  int get kurang => (sisaTunai - tunai).clamp(0, total);
  int get jumlahBon => bon ? total - dp : 0;

  bool get bisaSelesai {
    if (bon) {
      if (dp < 0 || dp >= total) return false;
      return !(dp > 0 && dpTransfer && (rekeningId == null || !dikonfirmasi));
    }
    if (transfer < 0 || transfer > total) return false;
    if (transfer > 0 && (rekeningId == null || !dikonfirmasi)) return false;
    return tunai >= sisaTunai && (sisaTunai > 0 ? tunai > 0 : true);
  }

  bool get adaTunai => sisaTunai > 0;

  /// Laci dibuka bila ada uang tunai masuk.
  bool get masukTunai => bon ? dp > 0 && !dpTransfer : adaTunai;

  List<Map<String, dynamic>> keJson() => bon
      ? [
          if (dp > 0 && dpTransfer) {'metode': 'transfer', 'jumlah': dp, 'rekening_id': rekeningId, 'dikonfirmasi': true},
          if (dp > 0 && !dpTransfer) {'metode': 'tunai', 'uang_diterima': dp},
        ]
      : [
          if (transfer > 0) {'metode': 'transfer', 'jumlah': transfer, 'rekening_id': rekeningId, 'dikonfirmasi': true, if (referensi != null && referensi!.isNotEmpty) 'referensi': referensi},
          if (adaTunai) {'metode': 'tunai', 'uang_diterima': tunai},
        ];

  /// Tambahan isi POST /transaksi untuk bon.
  Map<String, dynamic> keJsonBon() => bon ? {'bon': true, 'persetujuan_id': ?persetujuanId, 'token': ?token} : const {};
}
