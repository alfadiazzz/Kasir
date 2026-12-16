<?php

namespace App\Services\Impor;

use App\Exceptions\AturanBisnisException;
use DateTimeInterface;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Membaca CSV atau Excel (.xlsx) menjadi baris berkolom (K-113).
 * - Pemisah CSV dideteksi otomatis (`;` dari Excel berbahasa Indonesia, atau `,`).
 * - Nama kolom dinormalkan: huruf kecil, spasi → garis bawah.
 * - Baris kosong dilewati. Nomor baris mengikuti nomor baris di file (header = baris 1).
 */
class PembacaBerkas
{
    /** @return array{kolom: list<string>, baris: list<array{no: int, data: array<string, mixed>}>, desimal: string} */
    public function baca(string $path, string $namaFile): array
    {
        $ext = strtolower(pathinfo($namaFile, PATHINFO_EXTENSION));

        return match ($ext) {
            'csv', 'txt' => $this->csv($path),
            'xlsx' => $this->xlsx($path),
            default => throw new AturanBisnisException('Format file harus .csv atau .xlsx.'),
        };
    }

    private function csv(string $path): array
    {
        $isi = file_get_contents($path);
        if ($isi === false || trim($isi) === '') {
            throw new AturanBisnisException('File kosong.');
        }
        $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi); // BOM
        if (! mb_check_encoding($isi, 'UTF-8')) {
            $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
        }
        $barisPertama = strtok($isi, "\r\n");
        $pemisah = substr_count($barisPertama, ';') >= substr_count($barisPertama, ',') ? ';' : ',';

        $f = fopen('php://memory', 'r+');
        fwrite($f, $isi);
        rewind($f);
        $semua = [];
        while (($r = fgetcsv($f, null, $pemisah, '"', '')) !== false) {
            $semua[] = $r;
        }
        fclose($f);

        // Excel Indonesia memakai `;` dan desimal koma.
        return $this->susun($semua, $pemisah === ';' ? ',' : '.');
    }

    private function xlsx(string $path): array
    {
        $reader = new XlsxReader;
        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw new AturanBisnisException('File Excel tidak bisa dibuka. Pastikan formatnya .xlsx.');
        }
        $semua = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $semua[] = array_map(fn ($c) => $c instanceof DateTimeInterface ? $c->format('Y-m-d') : $c, $row->toArray());
            }
            break; // hanya sheet pertama
        }
        $reader->close();

        // Teks angka di Excel diperlakukan format Indonesia; sel angka sudah bertipe angka.
        return $this->susun($semua, ',');
    }

    private function susun(array $semua, string $desimal): array
    {
        $header = array_shift($semua) ?? [];
        $kolom = array_map(fn ($h) => preg_replace('/[^a-z0-9_]/', '', str_replace([' ', '-'], '_', mb_strtolower(trim((string) $h)))), $header);
        if (array_filter($kolom) === []) {
            throw new AturanBisnisException('Baris pertama file harus berisi nama kolom.');
        }
        $baris = [];
        foreach ($semua as $i => $r) {
            if (count(array_filter($r, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $data = [];
            foreach ($kolom as $j => $k) {
                if ($k === '') {
                    continue;
                }
                $v = $r[$j] ?? null;
                $data[$k] = is_string($v) ? trim($v) : $v;
            }
            $baris[] = ['no' => $i + 2, 'data' => $data];
        }
        if ($baris === []) {
            throw new AturanBisnisException('File tidak berisi data (hanya baris judul).');
        }
        if (count($baris) > 20000) {
            throw new AturanBisnisException('File terlalu besar (lebih dari 20.000 baris). Pecah menjadi beberapa file.');
        }

        return ['kolom' => array_values(array_filter($kolom)), 'baris' => $baris, 'desimal' => $desimal];
    }
}
