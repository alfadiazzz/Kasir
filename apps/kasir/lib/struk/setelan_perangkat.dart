import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../transaksi/state.dart';

/// Setelan per komputer Kasir (tidak dibagi lewat server): printer, lebar kertas, laci, bunyi.
class SetelanPerangkat {
  const SetelanPerangkat({this.printer, this.lebarMm = 58, this.laciOtomatis = true, this.bunyi = true});

  factory SetelanPerangkat.dariJson(Map<String, dynamic> j) => SetelanPerangkat(
        printer: j['printer'] as String?,
        lebarMm: (j['lebar_mm'] as int?) ?? 58,
        laciOtomatis: (j['laci_otomatis'] as bool?) ?? true,
        bunyi: (j['bunyi'] as bool?) ?? true,
      );

  final String? printer;
  final int lebarMm;
  final bool laciOtomatis;
  final bool bunyi;

  int get kolom => lebarMm == 80 ? 48 : 32;

  SetelanPerangkat salin({String? printer, int? lebarMm, bool? laciOtomatis, bool? bunyi}) => SetelanPerangkat(
        printer: printer ?? this.printer,
        lebarMm: lebarMm ?? this.lebarMm,
        laciOtomatis: laciOtomatis ?? this.laciOtomatis,
        bunyi: bunyi ?? this.bunyi,
      );

  Map<String, dynamic> keJson() => {'printer': printer, 'lebar_mm': lebarMm, 'laci_otomatis': laciOtomatis, 'bunyi': bunyi};
}

class SetelanNotifier extends Notifier<SetelanPerangkat> {
  static const _nama = 'setelan_perangkat';

  @override
  SetelanPerangkat build() {
    ref.read(penyimpananProvider).baca(_nama).then((d) {
      if (d is Map) {
        state = SetelanPerangkat.dariJson(d.cast<String, dynamic>());
        ref.read(bunyiAktifProvider.notifier).state = state.bunyi;
      }
    });
    return const SetelanPerangkat();
  }

  Future<void> ubah(SetelanPerangkat baru) async {
    state = baru;
    ref.read(bunyiAktifProvider.notifier).state = baru.bunyi;
    await ref.read(penyimpananProvider).tulis(_nama, baru.keJson());
  }
}

final setelanPerangkatProvider = NotifierProvider<SetelanNotifier, SetelanPerangkat>(SetelanNotifier.new);
