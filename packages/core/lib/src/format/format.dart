/// Format angka gaya Indonesia: titik pemisah ribuan, koma desimal.
/// Uang selalu integer Rupiah (tidak pernah double).
abstract final class FormatTani {
  /// 1250000 → "Rp1.250.000", -45000 → "-Rp45.000".
  static String rupiah(int nilai) {
    final tanda = nilai < 0 ? '-' : '';
    return '${tanda}Rp${ribuan(nilai.abs())}';
  }

  /// 1250000 → "1.250.000" (tanpa Rp, untuk struk dan tabel).
  static String ribuan(int nilai) {
    final s = nilai.abs().toString();
    final b = StringBuffer(nilai < 0 ? '-' : '');
    for (var i = 0; i < s.length; i++) {
      if (i > 0 && (s.length - i) % 3 == 0) b.write('.');
      b.write(s[i]);
    }
    return b.toString();
  }

  /// Jumlah desimal dari server ("2.500", "12.000") → "2,5", "12".
  /// Server mengirim jumlah sebagai string berdesimal titik, 3 angka.
  static String jumlah(String dariServer) {
    if (dariServer.startsWith('-')) return '-${jumlah(dariServer.substring(1))}'; // "-0.500" tidak boleh kehilangan minusnya
    final bagian = dariServer.split('.');
    final bulat = ribuan(int.parse(bagian[0]));
    if (bagian.length == 1) return bulat;
    final pecahan = bagian[1].replaceFirst(RegExp(r'0+$'), '');
    return pecahan.isEmpty ? bulat : '$bulat,$pecahan';
  }

  /// Sel laporan dari server menurut tipenya (rupiah, angka, jumlah, persen, tanggal, waktu, teks). Kosong = "–".
  static String menurutTipe(Object? nilai, String tipe) {
    if (nilai == null || nilai == '') return '–';
    String dua(int n) => '$n'.padLeft(2, '0');
    String tgl(DateTime d) => '${dua(d.day)}-${dua(d.month)}-${d.year}';
    switch (tipe) {
      case 'rupiah':
        return rupiah((nilai as num).toInt());
      case 'angka':
        return ribuan((nilai as num).toInt());
      case 'jumlah':
        return jumlah('$nilai');
      case 'persen':
        return '$nilai%';
      case 'tanggal':
        return tgl(DateTime.parse('$nilai'));
      case 'waktu':
        final d = DateTime.parse('$nilai').toLocal();
        return '${tgl(d)} ${dua(d.hour)}.${dua(d.minute)}';
      default:
        return '$nilai';
    }
  }

  /// Masukan pengguna "Rp1.250.000" / "1.250.000" / "1250000" → 1250000.
  /// Mengembalikan null kalau bukan angka bulat Rupiah yang sah.
  static int? bacaRupiah(String teks) {
    final bersih = teks.replaceAll(RegExp(r'[Rr][Pp]|\s|\.'), '');
    if (bersih.isEmpty || !RegExp(r'^-?\d+$').hasMatch(bersih)) return null;
    return int.tryParse(bersih);
  }

  /// Masukan jumlah "2,5" / "2.5" → "2.500" (format server, 3 desimal).
  /// Dibulatkan setengah ke atas ke 3 desimal tanpa memakai double.
  static String? bacaJumlah(String teks) {
    final t = teks.trim().replaceAll(',', '.');
    final m = RegExp(r'^(\d+)(?:\.(\d+))?$').firstMatch(t);
    if (m == null) return null;
    var bulat = BigInt.parse(m.group(1)!);
    var pecahan = (m.group(2) ?? '').padRight(4, '0');
    var tiga = BigInt.parse(pecahan.substring(0, 3));
    if (int.parse(pecahan[3]) >= 5) tiga += BigInt.one;
    if (tiga >= BigInt.from(1000)) {
      bulat += BigInt.one;
      tiga -= BigInt.from(1000);
    }
    return '$bulat.${tiga.toString().padLeft(3, '0')}';
  }

  /// Barcode minimal 8 angka, jadi isian jumlah dibatasi 6 angka di depan koma. Nol di depan ikut dihitung.
  static bool sepertiBarcode(String teks) => RegExp(r'^\d{7}').hasMatch(teks.trim());
}
