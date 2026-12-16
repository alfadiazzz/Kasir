<?php

namespace Tests\Unit;

use App\Support\Barcode;
use App\Support\Jumlah;
use App\Support\Pin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SatuanDanBarcodeTest extends TestCase
{
    public function test_konversi_satuan_ke_satuan_dasar(): void
    {
        $this->assertSame('24.000', Jumlah::keDasar('2', '12.000'));      // 2 dus × 12 botol
        $this->assertSame('50.000', Jumlah::keDasar('1', '50'));          // 1 sak = 50 kg
        $this->assertSame('2.500', Jumlah::keDasar('2.5', '1'));          // curah 2,5 kg
        $this->assertSame('0.250', Jumlah::keDasar('0.5', '0.5'));
    }

    public function test_jumlah_curah_dibulatkan_tiga_desimal_setengah_ke_atas(): void
    {
        $this->assertSame('2.556', Jumlah::bulat('2.5555'));
        $this->assertSame('2.555', Jumlah::bulat('2.5554'));
        $this->assertSame('3.000', Jumlah::bulat('2.9995'));
    }

    public function test_hitungan_tanpa_float(): void
    {
        // 0.1 + 0.2 dengan float = 0.30000000000000004
        $this->assertSame('0.300', Jumlah::tambah('0.1', '0.2'));
        $this->assertSame('-1.500', Jumlah::kurang('1', '2.5'));
        $this->assertSame('1.250,5', Jumlah::teks('1250.500'));
        $this->assertSame('24', Jumlah::teks('24.000'));
    }

    public static function barcodeSah(): array
    {
        return [
            'EAN-13 sah' => ['8992761111014', true],
            'EAN-13 digit cek salah' => ['8992761111015', false],
            'EAN-8 sah' => ['96385074', true],
            'EAN-8 digit cek salah' => ['96385075', false],
            'Code128 bebas' => ['DEC-100ML', true],
            'ada spasi' => ['DEC 100', false],
            'kosong' => ['', false],
        ];
    }

    #[DataProvider('barcodeSah')]
    public function test_validasi_barcode(string $kode, bool $sah): void
    {
        $this->assertSame($sah, Barcode::sah($kode));
    }

    public function test_kode_internal_ean13_awalan_20_dan_sah(): void
    {
        $kode = Barcode::kodeInternal(123);
        $this->assertSame(13, strlen($kode));
        $this->assertStringStartsWith('20', $kode);
        $this->assertTrue(Barcode::sah($kode));
        $this->assertNotSame($kode, Barcode::kodeInternal(124));
    }

    public function test_pin_mudah_ditolak_dan_pin_acak_sah(): void
    {
        foreach (['111111', '123456', '654321', '000000', '456789'] as $pin) {
            $this->assertTrue(Pin::terlaluMudah($pin), $pin);
        }
        $this->assertFalse(Pin::terlaluMudah('583920'));
        for ($i = 0; $i < 50; $i++) {
            $p = Pin::acak();
            $this->assertTrue(Pin::formatSah($p));
            $this->assertFalse(Pin::terlaluMudah($p));
        }
    }
}
