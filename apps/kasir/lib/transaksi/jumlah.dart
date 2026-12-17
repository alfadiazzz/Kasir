/// Jumlah desimal server ("2.500") ⇄ bilangan bulat per seribu. Tanpa double.
int milli(String jumlah) {
  final b = jumlah.split('.');
  final pecahan = b.length > 1 ? b[1].padRight(3, '0').substring(0, 3) : '000';
  return int.parse(b[0]) * 1000 + int.parse(pecahan);
}

String dariMilli(int nilai) => '${nilai ~/ 1000}.${(nilai % 1000).toString().padLeft(3, '0')}';
