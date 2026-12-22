<?php

namespace App\Services\Impor;

use App\Exceptions\AturanBisnisException;
use App\Models\Impor;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;

/** Alur dua langkah: unggah → pratinjau (tidak menulis data) → terapkan (semua-atau-tidak). */
class ImporService
{
    public function __construct(private PembacaBerkas $pembaca, private ImporKatalog $katalog, private ImporStokAwal $stokAwal, private ImporPelanggan $pelanggan) {}

    public function pratinjau(string $jenis, string $path, string $namaFile, Pengguna $oleh): Impor
    {
        $berkas = $this->pembaca->baca($path, $namaFile);
        [$kolom, $wajib] = match ($jenis) {
            'katalog' => [ImporKatalog::KOLOM, ImporKatalog::WAJIB],
            'stok_awal' => [ImporStokAwal::KOLOM, ['kode_lokasi', 'jumlah']],
            'pelanggan' => [ImporPelanggan::KOLOM, ['nama']],
        };
        $kurang = array_diff($wajib, $berkas['kolom']);
        if ($kurang) {
            throw new AturanBisnisException('Kolom berikut tidak ditemukan di file: '.implode(', ', $kurang).'. Unduh templat untuk melihat susunan kolom.');
        }
        if ($jenis === 'stok_awal' && ! array_intersect(['kode_produk', 'barcode'], $berkas['kolom'])) {
            throw new AturanBisnisException('File stok awal butuh kolom kode_produk atau barcode.');
        }
        $tidakDikenal = array_values(array_diff($berkas['kolom'], $kolom));

        $hasil = match ($jenis) {
            'katalog' => $this->katalog->periksa($berkas['baris'], $berkas['desimal']),
            'stok_awal' => $this->stokAwal->periksa($berkas['baris'], $berkas['desimal']),
            'pelanggan' => $this->pelanggan->periksa($berkas['baris'], $berkas['desimal'], $oleh),
        };
        if ($tidakDikenal) {
            $hasil['peringatan'][] = ['baris' => 1, 'pesan' => 'Kolom diabaikan karena tidak dikenal: '.implode(', ', $tidakDikenal).'.'];
        }

        return Impor::create([
            'jenis' => $jenis,
            'nama_file' => $namaFile,
            'status' => 'pratinjau',
            'ringkasan' => $hasil['ringkasan'] + ['jumlah_galat' => count($hasil['galat']), 'jumlah_peringatan' => count($hasil['peringatan'])],
            'galat' => $hasil['galat'],
            'peringatan' => $hasil['peringatan'],
            'baris' => $hasil['baris'],
            'pengguna_id' => $oleh->id,
        ]);
    }

    public function terapkan(Impor $impor, Pengguna $oleh): Impor
    {
        return DB::transaction(function () use ($impor, $oleh) {
            $impor = Impor::lockForUpdate()->findOrFail($impor->id);
            if ($impor->status !== 'pratinjau') {
                throw new AturanBisnisException("Impor ini sudah {$impor->status}.", 409);
            }
            if (! empty($impor->galat)) {
                throw new AturanBisnisException('Masih ada '.count($impor->galat).' galat. Perbaiki file lalu unggah ulang.');
            }
            if ($impor->created_at->lt(now()->subDay())) {
                throw new AturanBisnisException('Pratinjau ini sudah lebih dari 1 hari. Unggah ulang file supaya diperiksa dengan data terbaru.');
            }
            match ($impor->jenis) {
                'katalog' => $this->katalog->terapkan($impor->baris),
                'stok_awal' => $this->stokAwal->terapkan($impor->baris, $impor),
                'pelanggan' => $this->pelanggan->terapkan($impor->baris, $impor, $oleh),
            };
            $impor->update(['status' => 'diterapkan', 'diterapkan_pada' => now()]);

            return $impor;
        }, 3);
    }

    public function templat(string $jenis): string
    {
        [$kolom, $contoh] = match ($jenis) {
            'katalog' => [ImporKatalog::KOLOM, ImporKatalog::CONTOH],
            'stok_awal' => [ImporStokAwal::KOLOM, ImporStokAwal::CONTOH],
            'pelanggan' => [ImporPelanggan::KOLOM, ImporPelanggan::CONTOH],
            default => throw new AturanBisnisException('Jenis impor tidak dikenal.', 404),
        };
        $f = fopen('php://temp', 'r+');
        fwrite($f, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
        fputcsv($f, $kolom, ';', '"', '');
        foreach ($contoh as $r) {
            fputcsv($f, $r, ';', '"', '');
        }
        rewind($f);

        return stream_get_contents($f);
    }
}
