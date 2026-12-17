import 'package:flutter_test/flutter_test.dart';
import 'package:tani99_core/tani99_core.dart';
import 'package:tani99_kasir/data/penyimpanan.dart';
import 'package:tani99_kasir/transaksi/antrean_kirim.dart';

Transaksi _trx(int id) => Transaksi.dariJson({
      'id': id, 'nomor': 'T99-NGW-261217-00$id', 'dibuat_pada': '2026-12-17T09:00:00+07:00', 'status': 'selesai', 'tingkat': 'eceran', 'jumlah_item': 1,
      'total': 1000, 'dibayar': 1000, 'kembalian': 0, 'cetak_ulang': 0, 'lokasi': {'id': 2, 'kode': 'NGW', 'nama': 'N', 'jenis': 'cabang'},
      'kasir': {'id': 1, 'nama': 'K'}, 'pelanggan': null, 'baris': [], 'pembayaran': [],
    });

void main() {
  late PenyimpananMemori simpan;
  late List<String> kunciDikirim;
  late Object? Function() perilaku; // null = sukses, selain itu dilempar
  late List<int> berhasil;
  late List<String> gagal;

  AntreanKirim buat() => AntreanKirim(
        simpan: simpan,
        kirim: (isi, kunci) async {
          kunciDikirim.add(kunci);
          final e = perilaku();
          if (e != null) throw e;
          return HasilKirimTransaksi(_trx(kunciDikirim.length), const {});
        },
        saatBerhasil: (item, hasil) => berhasil.add(hasil.transaksi.id),
        saatDitolak: (item, galat) => gagal.add(galat.pesan),
      );

  setUp(() {
    simpan = PenyimpananMemori();
    kunciDikirim = [];
    berhasil = [];
    gagal = [];
    perilaku = () => null;
  });

  test('sukses langsung: antrean kosong lagi', () async {
    final a = buat();
    final h = await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {'x': 1}, keranjang: {}));
    expect(h, HasilAntrean.tersimpan);
    expect(berhasil, hasLength(1));
    expect(a.menunggu, 0);
  });

  test('koneksi putus: tetap di antrean, dikirim ulang dengan kunci SAMA, struk baru setelah tersimpan', () async {
    final a = buat();
    perilaku = () => GalatApi('putus', terputus: true);
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.menunggu);
    expect(berhasil, isEmpty, reason: 'belum ada struk sebelum server menyimpan');
    expect(a.menunggu, 1);

    perilaku = () => GalatApi('server', status: 503);
    await a.prosesSekali();
    expect(a.menunggu, 1);

    perilaku = () => null;
    await a.prosesSekali();
    expect(a.menunggu, 0);
    expect(berhasil, hasLength(1));
    expect(kunciDikirim.toSet(), {'k1'});
  });

  test('ditolak server (stok kurang): keluar dari antrean dan dilaporkan', () async {
    final a = buat();
    perilaku = () => GalatApi('Stok Decis tinggal 1.', status: 422);
    expect(await a.kirimSekarang(ItemKirim(kunci: 'k1', isi: {}, keranjang: {})), HasilAntrean.ditolak);
    expect(gagal, ['Stok Decis tinggal 1.']);
    expect(a.menunggu, 0);
  });

  test('antrean bertahan setelah aplikasi dimulai ulang', () async {
    final a = buat();
    perilaku = () => GalatApi('putus', terputus: true);
    await a.kirimSekarang(ItemKirim(kunci: 'k9', isi: {'a': 1}, keranjang: {'b': 2}));

    perilaku = () => null;
    final b = buat();
    await b.muat();
    expect(b.menunggu, 1);
    await b.prosesSekali();
    expect(kunciDikirim.last, 'k9');
    expect(b.menunggu, 0);
  });
}
