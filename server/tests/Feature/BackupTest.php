<?php

namespace Tests\Feature;

use App\Services\BackupService;
use App\Services\PengaturanService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** K-619. rclone diganti skrip kecil yang menyalin ke folder lain. */
class BackupTest extends TestCase
{
    private const DB_UJI = 'test_tani99_uji_backup';

    private string $kerja;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Process::run(['which', config('tani99.backup.mysqldump')])->successful() || ! Process::run(['which', config('tani99.backup.mysql')])->successful()) {
            $this->markTestSkipped('mysqldump/mysql tidak ada; isi BACKUP_MYSQLDUMP dan BACKUP_MYSQL di .env.');
        }
        $this->kerja = sys_get_temp_dir().'/uji-tani99-'.uniqid();
        File::makeDirectory("{$this->kerja}/jauh", 0755, true);
        $this->app->useStoragePath("{$this->kerja}/storage");
        File::makeDirectory("{$this->kerja}/storage/logs", 0755, true);
        file_put_contents("{$this->kerja}/rclone", <<<'SH'
            #!/bin/sh
            echo "$@" >> "$(dirname "$0")/log"
            [ -e "$(dirname "$0")/putus" ] && { echo "jaringan putus" >&2; exit 1; }
            case "$1" in
              copyto) cp "$2" "$3" ;;
              copy) mkdir -p "$3" && cp -R "$2/." "$3" ;;
              lsf) ls "$2" ;;
            esac
            SH);
        chmod("{$this->kerja}/rclone", 0755);
        config(['tani99.backup.rclone' => "{$this->kerja}/rclone", 'tani99.backup.tujuan' => "{$this->kerja}/jauh/", 'tani99.backup.db_uji' => self::DB_UJI]);
    }

    protected function tearDown(): void
    {
        if (isset($this->kerja)) {
            File::deleteDirectory($this->kerja);
        }
        parent::tearDown();
    }

    private function lokal(): array
    {
        return File::glob(storage_path('app/private/backup/*'));
    }

    public function test_backup_dikirim_lalu_bisa_dikembalikan_ke_database_lain(): void
    {
        $this->artisan('tani99:backup')->assertSuccessful();
        $this->assertCount(1, File::files("{$this->kerja}/jauh"));
        $this->assertCount(1, $this->lokal());
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->lokal()[0])), -4));

        DB::rollBack(); // di luar transaksi test: database uji baru dibuat setelah transaksinya dimulai
        try {
            $h = app(BackupService::class)->uji();
            $this->assertStringStartsWith('tani99-', $h['berkas']);
            $this->assertSame(DB::table('migrations')->count(), DB::table(self::DB_UJI.'.migrations')->count());
        } finally {
            DB::statement('DROP DATABASE IF EXISTS '.self::DB_UJI);
            DB::beginTransaction();
        }
    }

    public function test_foto_bukti_transfer_ikut_dikirim(): void
    {
        $this->artisan('tani99:backup')->assertSuccessful(); // belum ada foto: bukan galat
        Storage::fake('local');
        $foto = UploadedFile::fake()->create('bukti.jpg', 5)->store('bukti-pesanan', 'local');
        $this->artisan('tani99:backup')->assertSuccessful();
        $this->assertFileEquals(Storage::disk('local')->path($foto), "{$this->kerja}/jauh/$foto");
    }

    public function test_yang_lama_dihapus_menurut_pengaturan(): void
    {
        app(PengaturanService::class)->ubah(['backup_simpan_hari' => 10], null);
        File::ensureDirectoryExists(storage_path('app/private/backup'));
        foreach ([9 => 'tani99-baru.sql.gz', 11 => 'tani99-lama.sql.gz'] as $umur => $nama) {
            touch(storage_path("app/private/backup/$nama"), now()->subDays($umur)->timestamp);
        }
        $this->artisan('tani99:backup')->assertSuccessful();
        $nama = array_map('basename', $this->lokal());
        $this->assertContains('tani99-baru.sql.gz', $nama);
        $this->assertNotContains('tani99-lama.sql.gz', $nama);
        $this->assertStringContainsString('--min-age 10d --include tani99-*.sql.gz', file_get_contents("{$this->kerja}/log"));
        $this->assertSame(30, config('tani99.pengaturan.backup_simpan_hari.nilai'));
    }

    public function test_pengiriman_gagal_dilaporkan_dan_yang_lama_tidak_dihapus(): void
    {
        File::ensureDirectoryExists(storage_path('app/private/backup'));
        touch(storage_path('app/private/backup/tani99-lama.sql.gz'), now()->subDays(99)->timestamp);
        touch("{$this->kerja}/putus");
        $this->artisan('tani99:backup')->expectsOutputToContain('jaringan putus')->assertFailed();
        $this->assertCount(2, $this->lokal());

        config(['tani99.backup.tujuan' => null]);
        $this->artisan('tani99:backup')->expectsOutputToContain('BACKUP_TUJUAN belum diisi')->assertFailed();
    }

    public function test_uji_menolak_database_asli_dan_berkas_terpotong(): void
    {
        foreach ([DB::connection()->getDatabaseName(), 'tani99', 'x`; DROP DATABASE y; -- _uji_backup'] as $db) {
            config(['tani99.backup.db_uji' => $db]);
            $this->artisan('tani99:uji-backup')->expectsOutputToContain('ditolak')->assertFailed();
        }
        config(['tani99.backup.db_uji' => self::DB_UJI]);
        file_put_contents("{$this->kerja}/x.sql.gz", gzencode('CREATE TABLE a (b int);'));
        $this->artisan('tani99:uji-backup', ['berkas' => "{$this->kerja}/x.sql.gz"])->expectsOutputToContain('terpotong')->assertFailed();
    }

    public function test_dijadwalkan_setiap_hari(): void
    {
        $e = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'tani99:backup'));
        $this->assertSame('30 23 * * *', $e->expression);
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }
}
