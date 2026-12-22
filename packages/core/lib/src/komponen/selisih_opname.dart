import 'package:material_ui/material_ui.dart';

import '../model/tahap6.dart';
import '../tema/tema.dart';
import '../tema/warna.dart';
import 'pda.dart';

/// Satu selisih opname: tanggal, tercatat vs fisik, lalu selisih merah (kurang) atau biru (lebih), desain §4.5.
class BarisSelisih extends StatelessWidget {
  const BarisSelisih({super.key, required this.selisih, required this.satuan});

  final SelisihTanggal selisih;
  final String satuan;

  @override
  Widget build(BuildContext context) {
    final s = selisih;
    String j(String v) => Mili.teks(Mili.dari(v));
    final rincian = [if (s.kedaluwarsa != null) teksEdHari(s.kedaluwarsa), if (s.kondisi == 'rusak') 'rusak', 'tercatat ${j(s.sistem)}', 'fisik ${j(s.fisik)}'].join(' · ');
    return Row(children: [
      Expanded(child: Text(rincian, style: const TextStyle(fontFeatures: TemaTani.angka))),
      const SizedBox(width: 8),
      Text(
        '${s.kurang ? 'Kurang' : 'Lebih'} ${j(s.kurang ? s.selisih.substring(1) : s.selisih)} $satuan',
        style: TextStyle(fontWeight: FontWeight.w700, color: s.kurang ? WarnaTani.bata600 : WarnaTani.langit600, fontFeatures: TemaTani.angka),
      ),
    ]);
  }
}
