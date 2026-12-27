import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/katalog_lokal.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/data/sinkron_katalog.dart';

Map<String, dynamic> _produk(int i, {String nama = 'Produk', String stok = '5.000'}) => {
      'id': i, 'kode': 'P$i', 'kode_internal': '${100000 + i}', 'nama': '$nama $i', 'merek': null, 'kategori': 'Alat', 'dijual_curah': false,
      'punya_kedaluwarsa': false, 'stok': stok, 'ed_terdekat': null,
      'satuan': [
        for (final (k, f) in [(0, '1.000'), (1, '10.000')])
          {
            'id': i * 10 + k, 'nama': k == 0 ? 'botol' : 'dus', 'faktor': f, 'adalah_dasar': k == 0, 'barcode': '899${(i * 10 + k).toString().padLeft(9, '0')}',
            'harga': {for (final t in ['eceran', 'langganan', 'grosir']) t: {'harga': 1000 + i, 'sumber': 'dasar', 'berlaku_sampai': null}},
          },
      ],
    };

Map<String, dynamic> _halaman(List<Map<String, dynamic>> produk, {bool penuh = true, int? lanjut, String waktu = 'w1', int? jp, int? js, List<int> dihapus = const [], String? segarkan}) => {
      'waktu_server': waktu, 'penuh': penuh, 'segarkan_pada': segarkan, 'jumlah_produk': jp ?? produk.length, 'jumlah_satuan': js ?? produk.length * 2,
      'lanjut': lanjut, 'dihapus': dihapus, 'produk': produk,
    };

void main() {
  test('indeks: barcode, kode internal (satuan dasar), nama; 10.000 produk < 50 ms per scan', () {
    final k = KatalogLokal()..ganti([for (var i = 1; i <= 10000; i++) ProdukKatalog.dariJson(_produk(i))]);
    final sw = Stopwatch()..start();
    final h = k.cariBarcode('899${(7777 * 10 + 1).toString().padLeft(9, '0')}');
    sw.stop();
    expect(h?.produk.id, 7777);
    expect(h?.satuan.nama, 'dus');
    expect(sw.elapsedMilliseconds, lessThan(50));
    expect(k.cariBarcode('${100000 + 42}')?.satuan.nama, 'botol');
    expect(k.cariBarcode('tidak-ada'), isNull);
    sw..reset()..start();
    final hasil = k.cariNama('produk 99');
    sw.stop();
    expect(hasil.length, 8);
    expect(sw.elapsedMilliseconds, lessThan(50));
    expect(k.cariNama('produk 9999').first.id, 9999);
    expect(k.cariNama('p5000').first.id, 5000, reason: 'cocok juga dengan kode');
    expect(k.cariNama('  '), isEmpty);
  });

  test('sinkron penuh berhalaman menggabung halaman, menyimpan, dan memuat ulang', () async {
    final simpan = PenyimpananMemori();
    final halaman = <int?, Map<String, dynamic>>{
      null: _halaman([_produk(1), _produk(2)], lanjut: 2, jp: 3, js: 6),
      2: _halaman([_produk(3)], jp: 3, js: 6, waktu: 'w-halaman2'),
    };
    final dipanggil = <(String?, int?)>[];
    final katalog = KatalogLokal();
    final s = SinkronKatalog(katalog: katalog, simpan: simpan, ambil: ({sejak, setelah, batas = 1000}) async {
      dipanggil.add((sejak, setelah));
      return HalamanKatalog.dariJson(halaman[setelah]!);
    });
    await s.jalankan();
    expect(katalog.jumlah, 3);
    expect(dipanggil, [(null, null), (null, 2)]);

    final baru = KatalogLokal();
    final s2 = SinkronKatalog(katalog: baru, simpan: simpan, ambil: ({sejak, setelah, batas = 1000}) async => throw StateError('tidak boleh'));
    await s2.muatDariDisk();
    expect(baru.jumlah, 3, reason: 'katalog tersedia offline setelah restart');
    expect(s2.sejak, 'w1', reason: 'sejak = waktu server halaman PERTAMA');
  });

  test('sinkron inkremental: ubah, hapus; jumlah tidak cocok → ulang penuh', () async {
    final simpan = PenyimpananMemori();
    final katalog = KatalogLokal();
    var panggilan = 0;
    var mode = 'penuh';
    final s = SinkronKatalog(katalog: katalog, simpan: simpan, ambil: ({sejak, setelah, batas = 1000}) async {
      panggilan++;
      return HalamanKatalog.dariJson(switch (mode) {
        'penuh' => _halaman([_produk(1), _produk(2)]),
        'inkremental' => _halaman([_produk(1, stok: '9.000')], penuh: false, dihapus: [2], jp: 1, js: 2),
        'rusak' => _halaman([_produk(1)], penuh: false, jp: 5, js: 10),
        _ => _halaman([_produk(1), _produk(2), _produk(3), _produk(4), _produk(5)]),
      });
    });
    await s.jalankan();
    expect(katalog.produk(1)!.stok, '5.000');

    mode = 'inkremental';
    await s.jalankan();
    expect(katalog.produk(1)!.stok, '9.000');
    expect(katalog.produk(2), isNull);
    expect(katalog.jumlah, 1);

    panggilan = 0;
    mode = 'rusak'; // server bilang ada 5 produk tapi lokal 1 → sinkron penuh otomatis
    await s.jalankan();
    mode = 'lain';
    expect(panggilan, greaterThanOrEqualTo(2));
  });

  test('segarkan_pada yang sudah lewat memaksa sinkron penuh', () async {
    final s = SinkronKatalog(katalog: KatalogLokal(), simpan: PenyimpananMemori(), ambil: ({sejak, setelah, batas = 1000}) async {
      return HalamanKatalog.dariJson(_halaman([_produk(1)], segarkan: '2026-12-17T10:00:00+07:00'));
    });
    await s.jalankan();
    expect(s.perluPenuh(DateTime.parse('2026-12-17T09:00:00+07:00')), isFalse);
    expect(s.perluPenuh(DateTime.parse('2026-12-17T10:00:01+07:00')), isTrue);
  });

  test('jatah cabang: peta utuh dari halaman pertama, bertahan di disk, hilang saat tidak disebut lagi', () async {
    final simpan = PenyimpananMemori();
    var jatah = <String, String>{'1': '4.000'};
    Future<HalamanKatalog> ambil({String? sejak, int? setelah, int batas = 1000}) async => HalamanKatalog.dariJson(
        {..._halaman(sejak == null ? [_produk(1), _produk(2)] : [], penuh: sejak == null, jp: 2, js: 4), 'jatah_cabang': jatah});
    final katalog = KatalogLokal();
    final s = SinkronKatalog(katalog: katalog, simpan: simpan, ambil: ambil);
    await s.jalankan();
    expect(katalog.produk(1)!.bisaDijual, '1.000');
    expect(katalog.produk(2)!.bisaDijual, '5.000');
    katalog.perbaruiStok({'1': '4.500'}); // sesudah menjual, server mengirim stok apa adanya
    expect(katalog.produk(1)!.bisaDijual, '0.500');
    expect(katalog.cariBarcode('899000000010')!.produk.bisaDijual, '0.500');

    final dimuat = KatalogLokal();
    await SinkronKatalog(katalog: dimuat, simpan: simpan, ambil: ambil).muatDariDisk();
    expect(dimuat.produk(1)!.jatahCabang, '4.000');

    jatah = {};
    await s.jalankan();
    expect(katalog.produk(1)!.bisaDijual, '4.500');
  });
}
