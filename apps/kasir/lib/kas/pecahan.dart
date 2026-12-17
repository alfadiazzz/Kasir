/// Hitung uang di laci dari jumlah lembar per pecahan + total koin (Rp).
int hitungUang(Map<int, int> lembar, int koin) => lembar.entries.fold(koin, (a, e) => a + e.key * e.value);

/// Bentuk `rincian` untuk server: {"100000": lembar, ..., "koin": total Rp}; pecahan kosong dibuang.
Map<String, int> rincianServer(Map<int, int> lembar, int koin) => {
      for (final e in lembar.entries)
        if (e.value > 0) '${e.key}': e.value,
      if (koin > 0) 'koin': koin,
    };

List<int> pecahanDariSetelan(String? s) {
  final p = (s ?? '').split(';').map(int.tryParse).whereType<int>().toList();
  return p.isEmpty ? [100000, 50000, 20000, 10000, 5000, 2000, 1000] : p;
}
