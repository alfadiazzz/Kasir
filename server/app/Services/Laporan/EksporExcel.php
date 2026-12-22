<?php

namespace App\Services\Laporan;

use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Laporan → .xlsx: lembar Ringkasan lalu satu lembar per tabel. Angka tetap angka supaya bisa dijumlahkan. */
class EksporExcel
{
    private const FORMAT = ['rupiah' => '#,##0', 'angka' => '0', 'jumlah' => '#,##0.###', 'persen' => '0"%"', 'tanggal' => 'dd/mm/yyyy', 'waktu' => 'dd/mm/yyyy hh:mm'];

    /** @var array<string, Style> */
    private array $gaya;

    public function __construct()
    {
        $this->gaya = array_map(fn ($f) => (new Style)->withFormat($f), self::FORMAT);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $keterangan  baris judul: periode, cabang, dibuat
     * @return string alamat berkas sementara; pemanggil yang menghapus
     */
    public function tulis(string $judul, array $keterangan, array $laporan): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tani99-laporan-');
        $tebal = (new Style)->withFontBold(true);
        $w = new Writer;
        $w->openToFile($path);
        $lembar = $w->getCurrentSheet();
        $lembar->setName('Ringkasan');
        $lembar->setColumnWidth(32, 1, 2);
        $w->addRow(new Row([new StringCell($judul, $tebal)]));
        foreach ($keterangan as [$a, $b]) {
            $w->addRow(new Row([new StringCell($a), new StringCell($b)]));
        }
        $w->addRow(new Row([new StringCell('')]));
        foreach ($laporan['ringkasan'] as $r) {
            $w->addRow(new Row([new StringCell($r['label']), $this->sel($r['nilai'], $r['tipe'])]));
        }
        foreach ($laporan['catatan'] as $c) {
            $w->addRow(new Row([new StringCell($c)]));
        }
        foreach ($laporan['tabel'] as $t) {
            $lembar = $w->addNewSheetAndMakeItCurrent();
            $lembar->setName(mb_substr($t->judul, 0, 31));
            $lembar->setColumnWidthForRange(18, 1, count($t->kolom));
            $w->addRow(new Row(array_map(fn ($k) => new StringCell($k[1], $tebal), $t->kolom)));
            foreach ($t->semua() as $baris) {
                $w->addRow(new Row(array_map(fn ($k) => $this->sel($baris[$k[0]] ?? null, $k[2]), $t->kolom)));
            }
        }
        $w->close();

        return $path;
    }

    private function sel(mixed $nilai, string $tipe): Cell
    {
        return match (true) {
            $nilai === null || $nilai === '' => Cell::fromValue(null),
            // Bukan Cell::fromValue: teks berawalan "=" akan dijadikan rumus.
            $tipe === 'teks' => new StringCell((string) $nilai),
            $tipe === 'jumlah' => Cell::fromValue((float) $nilai, $this->gaya[$tipe]),
            $tipe === 'tanggal', $tipe === 'waktu' => Cell::fromValue(Carbon::parse($nilai)->toDateTimeImmutable(), $this->gaya[$tipe]),
            default => Cell::fromValue((int) $nilai, $this->gaya[$tipe]),
        };
    }
}
