import 'package:tani99_core/tani99_core.dart';

/// Pulsa buka laci uang: ESC p 0 (pin 2) 25 ms hidup, 250 ms mati. Dikirim lewat printer struk.
const laci = [0x1B, 0x70, 0x00, 0x19, 0xFA];

const _labelTingkat = {'eceran': 'Eceran', 'langganan': 'Langganan', 'grosir': 'Grosir'};

/// Penyusun struk ESC/POS (desain §3.5), Dart murni supaya bisa diuji byte demi byte.
/// 58 mm = 32 kolom, 80 mm = 48 kolom. Semua teks dipaksa ASCII (code page printer berbeda-beda).
class StrukEscPos {
  const StrukEscPos({required this.namaToko, required this.tagline, required this.catatanKaki});

  final String namaToko;
  final String tagline;
  final String catatanKaki;

  List<int> struk(Transaksi t, {required int kolom, bool ulang = false, bool bukaLaci = false}) {
    final o = _Penulis(kolom)..awal();
    if (bukaLaci) o.mentah(laci);
    o..tengah(namaToko, tebal: true)..tengah(tagline)..tengah(t.namaLokasi);
    if (ulang) o.tengah('*** CETAK ULANG ***', tebal: true);
    o
      ..garis()
      ..kiri(t.nomor)
      ..kiri(_tanggal(t.dibuatPada.toLocal()))
      ..kiri('Kasir: ${t.namaKasir}');
    if (t.pelanggan != null) o.kiri('Pelanggan: ${t.pelanggan!.nama} (${_labelTingkat[t.tingkat] ?? t.tingkat})');
    o.garis();
    for (final b in t.baris) {
      o
        ..kiri(b.namaProduk)
        ..kananKiri('  ${FormatTani.jumlah(b.jumlah)} ${b.namaSatuan} x ${FormatTani.ribuan(b.hargaSatuan)}', FormatTani.ribuan(b.subtotal));
    }
    o
      ..garis()
      ..kananKiri('TOTAL', FormatTani.ribuan(t.total), tebal: true);
    for (final p in t.pembayaran) {
      final label = p.metode == 'tunai' ? 'Tunai' : 'Transfer${p.bank != null ? ' ${p.bank}' : ''}';
      o.kananKiri(label, FormatTani.ribuan(p.metode == 'tunai' ? (p.uangDiterima ?? p.jumlah) : p.jumlah));
    }
    if (t.kembalian > 0) o.kananKiri('Kembali', FormatTani.ribuan(t.kembalian));
    o
      ..garis()
      ..tengah(catatanKaki)
      ..akhir();
    return o.bytes;
  }

  List<int> ujiCetak({required int kolom, bool bukaLaci = false}) {
    final o = _Penulis(kolom)..awal();
    if (bukaLaci) o.mentah(laci);
    o
      ..tengah('UJI CETAK', tebal: true)
      ..tengah(namaToko)
      ..garis()
      ..kananKiri('Lebar', '$kolom kolom')
      ..kiri('0123456789' * 5)
      ..garis()
      ..tengah('Struk terbaca jelas = printer siap')
      ..akhir();
    return o.bytes;
  }

  /// Label rak (B4): nama, barcode EAN-13 (atau CODE128 bila bukan 13 digit), harga Eceran. [salinan] lembar berturut-turut.
  List<int> label({required String nama, required String barcode, required int harga, required int kolom, int salinan = 1}) {
    final o = _Penulis(kolom)..awal();
    for (var i = 0; i < salinan; i++) {
      o
        ..tengah(nama, tebal: true)
        ..tengah(FormatTani.rupiah(harga), tebal: true)
        ..barcode(barcode)
        ..mentah(const [0x0A, 0x0A]);
    }
    o.akhir();
    return o.bytes;
  }

  static String _tanggal(DateTime d) {
    String p(int n) => n.toString().padLeft(2, '0');
    return '${p(d.day)}/${p(d.month)}/${d.year} ${p(d.hour)}:${p(d.minute)}';
  }
}

class _Penulis {
  _Penulis(this.kolom);

  final int kolom;
  final List<int> bytes = [];

  void mentah(List<int> b) => bytes.addAll(b);
  void awal() => mentah(const [0x1B, 0x40]); // ESC @ (reset)
  void akhir() => mentah(const [0x0A, 0x0A, 0x0A, 0x1D, 0x56, 0x42, 0x00]); // feed 3 baris lalu GS V 66 0 (potong parsial)

  static String _ascii(String s) => String.fromCharCodes(s.runes.map((r) => r >= 0x20 && r <= 0x7E ? r : (r == 0x2014 || r == 0x00B7 ? 0x2D : 0x3F)));

  void _baris(String s) {
    bytes.addAll(_ascii(s).codeUnits);
    bytes.add(0x0A);
  }

  void _tebal(bool ya) => mentah([0x1B, 0x45, ya ? 1 : 0]);

  List<String> _bungkus(String s) {
    final hasil = <String>[];
    var sisa = _ascii(s).trim();
    while (sisa.length > kolom) {
      var potong = sisa.lastIndexOf(' ', kolom);
      if (potong <= 0) potong = kolom;
      hasil.add(sisa.substring(0, potong).trimRight());
      sisa = sisa.substring(potong).trimLeft();
    }
    if (sisa.isNotEmpty) hasil.add(sisa);
    return hasil;
  }

  void kiri(String s) => _bungkus(s).forEach(_baris);

  void tengah(String s, {bool tebal = false}) {
    if (tebal) _tebal(true);
    for (final l in _bungkus(s)) {
      _baris(' ' * ((kolom - l.length) ~/ 2) + l);
    }
    if (tebal) _tebal(false);
  }

  void garis() => _baris('-' * kolom);

  /// GS H 2 (angka di bawah) · GS h 60 (tinggi) · GS w 2 (lebar) · GS k: EAN-13 (m=2) atau CODE128 set B (m=73).
  void barcode(String kode) {
    mentah(const [0x1B, 0x61, 0x01, 0x1D, 0x48, 0x02, 0x1D, 0x68, 60, 0x1D, 0x77, 2]); // rata tengah + parameter
    if (RegExp(r'^\d{13}$').hasMatch(kode)) {
      mentah([0x1D, 0x6B, 0x02, ...kode.codeUnits, 0x00]);
    } else {
      final d = [0x7B, 0x42, ..._ascii(kode).codeUnits];
      mentah([0x1D, 0x6B, 0x49, d.length, ...d]);
    }
    mentah(const [0x0A, 0x1B, 0x61, 0x00]); // kembali rata kiri
  }

  /// Teks kiri dan kanan dalam satu baris selebar kolom; kalau tidak muat, kanan turun ke baris berikutnya.
  void kananKiri(String kiri, String kanan, {bool tebal = false}) {
    final k = _ascii(kiri);
    final n = _ascii(kanan);
    if (tebal) _tebal(true);
    if (k.length + n.length + 1 <= kolom) {
      _baris(k + ' ' * (kolom - k.length - n.length) + n);
    } else {
      _baris(k.substring(0, (kolom - 1).clamp(0, k.length)));
      _baris(' ' * (kolom - n.length).clamp(0, kolom) + n);
    }
    if (tebal) _tebal(false);
  }
}
