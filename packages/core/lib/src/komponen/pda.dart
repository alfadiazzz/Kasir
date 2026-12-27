import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../format/format.dart';
import '../tema/tema.dart';
import '../tema/warna.dart';

/// Jumlah desimal server ("12.500") ↔ bilangan bulat mili (12500), supaya hitungan di aplikasi tanpa double.
abstract final class Mili {
  static int dari(String s) {
    final b = (FormatTani.bacaJumlah(s.startsWith('-') ? s.substring(1) : s) ?? '0.000').split('.');
    final n = int.parse(b[0]) * 1000 + int.parse(b[1]);
    return s.startsWith('-') ? -n : n;
  }

  static String keServer(int mili) {
    final t = mili < 0 ? '-' : '';
    final a = mili.abs();
    return '$t${a ~/ 1000}.${(a % 1000).toString().padLeft(3, '0')}';
  }

  /// 12500 → "12,5" untuk ditampilkan.
  static String teks(int mili) => (mili < 0 ? '-' : '') + FormatTani.jumlah(keServer(mili.abs()));
}

/// Bunyi PDA (desain §2.7): bip pendek saat berhasil, dua bunyi rendah saat gagal. Bisa dimatikan.
abstract final class BunyiPda {
  static bool aktif = true;

  static void berhasil() {
    if (aktif) SystemSound.play(SystemSoundType.click);
  }

  static Future<void> gagal() async {
    if (!aktif) return;
    await SystemSound.play(SystemSoundType.alert);
    await Future<void>.delayed(const Duration(milliseconds: 180));
    await SystemSound.play(SystemSoundType.alert);
  }
}

/// Kolom scan untuk scanner SEUIC mode keyboard/wedge: selalu fokus, Enter mengirim kode lalu kosong lagi.
class KolomScan extends StatefulWidget {
  const KolomScan({super.key, required this.onScan, this.petunjuk = 'Scan barang…', this.aktif = true, this.kamera});

  final ValueChanged<String> onScan;

  /// Membuka kamera dan mengembalikan kodenya, untuk HP tanpa scanner (K-617). Null = tanpa tombol kamera.
  final Future<String?> Function(BuildContext context)? kamera;
  final String petunjuk;
  final bool aktif;

  @override
  State<KolomScan> createState() => _KolomScanState();
}

class _KolomScanState extends State<KolomScan> {
  final _c = TextEditingController();
  final _fokus = FocusNode();

  @override
  void dispose() {
    _c.dispose();
    _fokus.dispose();
    super.dispose();
  }

  void _kirim(String v) {
    final kode = v.trim();
    _c.clear();
    if (kode.isNotEmpty) widget.onScan(kode);
    // Fokus kembali supaya scan berikutnya langsung masuk tanpa mengetuk.
    _fokus.requestFocus();
  }

  Future<void> _pindai() async {
    final kode = await widget.kamera!(context);
    if (mounted) _kirim(kode ?? '');
  }

  @override
  Widget build(BuildContext context) {
    return TextField(
      key: const Key('kolom-scan'),
      controller: _c,
      focusNode: _fokus,
      autofocus: true,
      enabled: widget.aktif,
      textInputAction: TextInputAction.done,
      decoration: InputDecoration(
        prefixIcon: const Icon(LucideIcons.scanBarcode),
        hintText: widget.petunjuk,
        suffixIcon: widget.kamera == null
            ? null
            : IconButton(tooltip: 'Scan dengan kamera', onPressed: widget.aktif ? _pindai : null, icon: const Icon(LucideIcons.camera)),
      ),
      onSubmitted: _kirim,
    );
  }
}

/// Tombol − / angka / + besar (desain §4.1). Mengetuk angka membuka keypad numerik.
class PenghitungJumlah extends StatelessWidget {
  const PenghitungJumlah({super.key, required this.mili, required this.onUbah, this.boleh0 = false, this.desimal = false, this.satuan});

  final int mili;
  final ValueChanged<int> onUbah;
  final bool boleh0;
  final bool desimal;
  final String? satuan;

  Future<void> _ketik(BuildContext context) async {
    final c = TextEditingController(text: Mili.teks(mili).replaceAll('.', ''));
    String? galat;
    final hasil = await showDialog<String>(
      context: context,
      builder: (_) => StatefulBuilder(builder: (ctx, atur) {
        void ok() {
          // Scan barang berikutnya saat dialog terbuka jangan diterima sebagai jumlah.
          if (FormatTani.sepertiBarcode(c.text)) {
            c.clear();
            atur(() => galat = 'Itu seperti barcode, bukan jumlah. Isi jumlah barang ini dulu.');
            return;
          }
          Navigator.pop(ctx, c.text);
        }

        return AlertDialog(
          title: Text('Jumlah${satuan != null ? ' ($satuan)' : ''}'),
          content: TextField(
            controller: c,
            autofocus: true,
            keyboardType: TextInputType.numberWithOptions(decimal: desimal),
            style: TemaTani.angkaBesar(ukuran: 28, warna: WarnaTani.arang900),
            decoration: InputDecoration(errorText: galat, errorMaxLines: 3),
            // Kosong: setelah Enter dari scanner isian tetap fokus, siap diketik.
            onEditingComplete: () {},
            onSubmitted: (_) => ok(),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
            FilledButton(onPressed: ok, child: const Text('OK')),
          ],
        );
      }),
    );
    if (hasil == null) return;
    final j = FormatTani.bacaJumlah(hasil);
    if (j == null) return;
    final m = Mili.dari(j);
    if (!desimal && m % 1000 != 0) return;
    if (m > 0 || boleh0) onUbah(m);
  }

  @override
  Widget build(BuildContext context) {
    final min = boleh0 ? 0 : 1000;
    return Row(mainAxisSize: MainAxisSize.min, children: [
      _Tombol(ikon: LucideIcons.minus, label: 'Kurangi', onTap: mili - 1000 >= min ? () => onUbah(mili - 1000) : null),
      InkWell(
        onTap: () => _ketik(context),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minWidth: 88, minHeight: UkuranTani.tombolUtamaPda),
          child: Center(child: Text(Mili.teks(mili), style: TemaTani.angkaBesar(ukuran: 28, warna: WarnaTani.arang900))),
        ),
      ),
      _Tombol(ikon: LucideIcons.plus, label: 'Tambah', onTap: () => onUbah(mili + 1000)),
    ]);
  }
}

class _Tombol extends StatelessWidget {
  const _Tombol({required this.ikon, required this.label, required this.onTap});

  final IconData ikon;
  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => SizedBox(
        width: UkuranTani.tombolUtamaPda,
        height: UkuranTani.tombolUtamaPda,
        child: IconButton.outlined(tooltip: label, onPressed: onTap, icon: Icon(ikon, size: 28)),
      );
}

/// Pemilih ED bulan/tahun yang besar. Hasil = hari terakhir bulan itu ("2027-06-30"); ED barang umumnya ditulis bulan/tahun.
/// [bolehLewat]: opname juga menghitung barang yang sudah lewat tanggal.
Future<String?> pilihKedaluwarsa(BuildContext context, {String? awal, bool bolehLewat = false}) {
  final now = DateTime.now();
  final mulai = awal != null ? DateTime.parse(awal) : DateTime(now.year + 1, now.month);
  var bulan = mulai.month;
  var tahun = mulai.year;
  const namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  return showDialog<String>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, atur) => AlertDialog(
        title: const Text('Tanggal kedaluwarsa'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            IconButton(tooltip: 'Tahun sebelumnya', onPressed: bolehLewat || tahun > now.year ? () => atur(() => tahun--) : null, icon: const Icon(LucideIcons.chevronLeft)),
            Text('$tahun', style: TemaTani.angkaBesar(ukuran: 28, warna: WarnaTani.arang900)),
            IconButton(tooltip: 'Tahun berikutnya', onPressed: () => atur(() => tahun++), icon: const Icon(LucideIcons.chevronRight)),
          ]),
          const SizedBox(height: 8),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (var i = 1; i <= 12; i++)
              SizedBox(
                width: 72,
                height: UkuranTani.targetSentuh,
                child: ChoiceChip(
                  label: Center(child: Text(namaBulan[i - 1])),
                  selected: bulan == i,
                  onSelected: (_) => atur(() => bulan = i),
                ),
              ),
          ]),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () {
              final akhir = DateTime(tahun, bulan + 1, 0);
              Navigator.pop(ctx, '${akhir.year}-${akhir.month.toString().padLeft(2, '0')}-${akhir.day.toString().padLeft(2, '0')}');
            },
            child: const Text('Pilih'),
          ),
        ],
      ),
    ),
  );
}

/// "2027-06-30" → "06/2027" (cara ED ditulis di kemasan).
String teksEd(String? ed) => ed == null ? 'tanpa ED' : 'ED ${ed.substring(5, 7)}/${ed.substring(0, 4)}';

/// Seperti [teksEd], ditambah harinya kalau bukan akhir bulan, supaya dua batch di bulan yang sama bisa dibedakan.
String teksEdHari(String? ed) {
  if (ed == null) return teksEd(ed);
  final d = DateTime.parse(ed);
  return d.day == DateTime(d.year, d.month + 1, 0).day ? teksEd(ed) : 'ED ${ed.substring(8)}/${ed.substring(5, 7)}/${ed.substring(0, 4)}';
}

/// Tombol utama PDA: lebar penuh, 56 px, selalu di bawah layar (desain §4.1).
class TombolBawah extends StatelessWidget {
  const TombolBawah({super.key, required this.label, required this.onPressed, this.memuat = false});

  final String label;
  final VoidCallback? onPressed;
  final bool memuat;

  @override
  Widget build(BuildContext context) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: SizedBox(
            width: double.infinity,
            height: UkuranTani.tombolUtamaPda,
            child: FilledButton(
              onPressed: memuat ? null : onPressed,
              child: memuat ? const SizedBox.square(dimension: 24, child: CircularProgressIndicator(strokeWidth: 3)) : Text(label),
            ),
          ),
        ),
      );
}
