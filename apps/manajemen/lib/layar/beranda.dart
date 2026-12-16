import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:tani99_core/tani99_core.dart';

/// Tahap 1: sapaan + ringkasan data. Omzet per cabang dibuat di Tahap 5 (desain.md §5.2).
class LayarBeranda extends ConsumerStatefulWidget {
  const LayarBeranda({super.key, required this.sesi});

  final StatusSesi sesi;

  @override
  ConsumerState<LayarBeranda> createState() => _LayarBerandaState();
}

class _LayarBerandaState extends ConsumerState<LayarBeranda> {
  late Future<Map<String, int>> _ringkasan = _muat();

  Future<Map<String, int>> _muat() async {
    final api = ref.read(klienApiProvider);
    final lokasi = await api.get('/lokasi');
    final produk = await api.get('/produk', query: {'per_halaman': 1});
    var menunggu = 0;
    if (widget.sesi.boleh('persetujuan.lihat')) {
      final p = await api.get('/persetujuan', query: {'status': 'menunggu'});
      menunggu = (p['meta']?['total'] as int?) ?? (p['data'] as List).length;
    }
    return {
      'cabang': (lokasi['data'] as List).where((l) => l['jenis'] == 'cabang').length,
      'produk': (produk['meta']?['total'] as int?) ?? 0,
      'menunggu': menunggu,
    };
  }

  String _salam() {
    final j = DateTime.now().hour;
    return j < 11
        ? 'Selamat pagi'
        : j < 15
        ? 'Selamat siang'
        : j < 18
        ? 'Selamat sore'
        : 'Selamat malam';
  }

  @override
  Widget build(BuildContext context) {
    final t = Theme.of(context).textTheme;
    return RefreshIndicator(
      onRefresh: () async => setState(() => _ringkasan = _muat()),
      child: ListView(
        padding: const EdgeInsets.all(24),
        children: [
          Text('${_salam()}, ${widget.sesi.pengguna!.nama}', style: t.headlineSmall),
          Text(DateFormat('EEEE, d MMM y', 'id').format(DateTime.now()), style: t.bodyMedium?.copyWith(color: WarnaTani.arang600)),
          const SizedBox(height: 24),
          FutureBuilder(
            future: _ringkasan,
            builder: (context, snap) {
              if (snap.hasError) return KotakGalat(snap.error.toString());
              if (!snap.hasData) return const LinearProgressIndicator();
              final r = snap.data!;
              return Wrap(
                spacing: 16,
                runSpacing: 16,
                children: [
                  _Kartu(judul: 'Cabang', nilai: '${r['cabang']}'),
                  _Kartu(judul: 'Produk', nilai: FormatTani.ribuan(r['produk']!)),
                  if (widget.sesi.boleh('persetujuan.lihat')) _Kartu(judul: 'Menunggu persetujuan', nilai: '${r['menunggu']}', peringatan: r['menunggu']! > 0),
                ],
              );
            },
          ),
          const SizedBox(height: 24),
          Text('Omzet harian per cabang tampil di sini setelah fitur kasir (Tahap 2) dan beranda owner (Tahap 5) selesai.', style: t.bodySmall),
        ],
      ),
    );
  }
}

class _Kartu extends StatelessWidget {
  const _Kartu({required this.judul, required this.nilai, this.peringatan = false});

  final String judul;
  final String nilai;
  final bool peringatan;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: 200,
    child: Card(
      color: peringatan ? WarnaTani.gabah100 : null,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(judul.toUpperCase(), style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 8),
            Text(nilai, style: TemaTani.angkaBesar(ukuran: 32, warna: WarnaTani.arang900)),
          ],
        ),
      ),
    ),
  );
}
