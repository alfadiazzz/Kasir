/// Pilihan pembayaran di dialog Bayar. Aturan sama dengan server: transfer ≤ total dan wajib dikonfirmasi,
/// tunai menutup sisanya, kembalian hanya dari tunai.
class RencanaBayar {
  RencanaBayar({required this.total});

  final int total;
  int tunai = 0; // uang yang diterima
  int transfer = 0;
  int? rekeningId;
  bool dikonfirmasi = false;
  String? referensi;

  int get sisaTunai => total - transfer;
  int get kembalian => tunai > sisaTunai && sisaTunai >= 0 ? tunai - sisaTunai : 0;
  int get kurang => (sisaTunai - tunai).clamp(0, total);

  bool get bisaSelesai {
    if (transfer < 0 || transfer > total) return false;
    if (transfer > 0 && (rekeningId == null || !dikonfirmasi)) return false;
    return tunai >= sisaTunai && (sisaTunai > 0 ? tunai > 0 : true);
  }

  bool get adaTunai => sisaTunai > 0;

  List<Map<String, dynamic>> keJson() => [
        if (transfer > 0) {'metode': 'transfer', 'jumlah': transfer, 'rekening_id': rekeningId, 'dikonfirmasi': true, if (referensi != null && referensi!.isNotEmpty) 'referensi': referensi},
        if (adaTunai) {'metode': 'tunai', 'uang_diterima': tunai},
      ];
}
