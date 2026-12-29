<?php

namespace App\Services;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Backup database harian ke tempat terpisah, dan uji mengembalikannya ke database lain (K-619). */
class BackupService
{
    private const POLA = 'tani99-*.sql.gz';

    public function __construct(private PengaturanService $pengaturan) {}

    /** Selalu membuat salinan di server dulu; melempar galat kalau salinan terpisahnya gagal. */
    public function buat(): string
    {
        File::ensureDirectoryExists($this->folder(), 0700);
        $sql = $this->folder().'/tani99-'.now()->format('Ymd-His').'.sql';
        try {
            $this->denganAkun(fn ($akun) => $this->jalankan([
                config('tani99.backup.mysqldump'), $akun, '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces',
                '--hex-blob', '--default-character-set=utf8mb4', "--result-file=$sql", $this->database(),
            ], 'Backup database gagal'));
            if (! $this->lengkap($sql)) {
                throw new RuntimeException('Backup database gagal: berkasnya terpotong. Periksa sisa ruang disk.');
            }
            chmod($sql, 0600);
            $this->jalankan(['gzip', '-f', $sql], 'Backup gagal dimampatkan');
        } catch (\Throwable $e) {
            File::delete([$sql, "$sql.gz"]);
            throw $e;
        }
        $berkas = "$sql.gz";

        if (! $this->tujuan()) {
            throw new RuntimeException("BACKUP_TUJUAN belum diisi, jadi backup hanya ada di server ini: $berkas");
        }
        $this->rclone(['copyto', $berkas, $this->tujuan().'/'.basename($berkas)], "Backup hanya ada di server ini ($berkas); pengiriman ke {$this->tujuan()} gagal");

        // Foto bukti transfer: hanya yang baru yang terkirim, dan tidak pernah dihapus di tujuan.
        $foto = Storage::disk('local')->path('bukti-pesanan');
        if (is_dir($foto)) {
            $this->rclone(['copy', $foto, $this->tujuan().'/bukti-pesanan'], 'Database sudah aman, tetapi foto bukti transfer gagal dikirim');
        }

        // Yang lama dihapus hanya setelah yang baru aman di kedua tempat.
        $hari = max(1, (int) $this->pengaturan->get('backup_simpan_hari'));
        foreach (File::glob($this->folder().'/'.self::POLA) as $f) {
            if ($f !== $berkas && File::lastModified($f) < now()->subDays($hari)->timestamp) {
                File::delete($f);
            }
        }
        $this->rclone(['delete', $this->tujuan(), '--min-age', "{$hari}d", '--include', self::POLA], 'Backup baru sudah aman, tetapi backup lama di tempat terpisah gagal dihapus');

        return $berkas;
    }

    /**
     * Mengembalikan backup ke database uji, lalu memeriksanya. Tanpa berkas: backup terbaru dari tempat terpisah.
     *
     * @return array{berkas: string, database: string, tabel: int, transaksi: int, terakhir: ?string}
     */
    public function uji(?string $berkas = null): array
    {
        $db = config('tani99.backup.db_uji') ?: $this->database().'_uji_backup';
        if ($db === $this->database() || ! preg_match('/^[A-Za-z0-9_]+_uji_backup$/', $db)) {
            throw new RuntimeException("Database uji \"$db\" ditolak: namanya harus berakhiran _uji_backup, karena isinya akan dihapus.");
        }
        $unduhan = null;
        if ($berkas === null) {
            [$nama, $unduhan] = $this->unduhTerbaru();
            $berkas = $unduhan;
        } elseif (! is_file($berkas)) {
            throw new RuntimeException("Berkas $berkas tidak ada.");
        }
        $sql = tempnam(sys_get_temp_dir(), 'uji-backup');
        try {
            $this->jalankan(['sh', '-c', 'gzip -dc "$1" > "$2"', 'sh', $berkas, $sql], 'Berkas backup rusak');
            if (! $this->lengkap($sql)) {
                throw new RuntimeException('Berkas backup terpotong.');
            }
            $this->denganAkun(fn ($akun) => $this->jalankan([config('tani99.backup.mysql'), $akun, '-e', "DROP DATABASE IF EXISTS `$db`; CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"], 'Database uji gagal dibuat'));
            $this->denganAkun(fn ($akun) => $this->jalankan(['sh', '-c', '"$1" "$2" --default-character-set=utf8mb4 "$3" < "$4"', 'sh', config('tani99.backup.mysql'), $akun, $db, $sql], 'Backup gagal dikembalikan'));

            return ['berkas' => $nama ?? basename($berkas), 'database' => $db] + $this->periksa($db);
        } finally {
            File::delete(array_filter([$sql, $unduhan]));
        }
    }

    private function periksa(string $db): array
    {
        $tabel = fn (string $d) => collect(DB::select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?', [$d]))->pluck('t');
        if ($hilang = $tabel($this->database())->diff($tabel($db))->all()) {
            throw new RuntimeException('Tabel ini tidak ada di hasil backup: '.implode(', ', $hilang).'.');
        }
        $beda = DB::selectOne("SELECT COUNT(*) AS n FROM `$db`.batch_stok b LEFT JOIN (SELECT batch_id, SUM(jumlah) AS jumlah FROM `$db`.mutasi_stok GROUP BY batch_id) m ON m.batch_id = b.id WHERE b.jumlah <> COALESCE(m.jumlah, 0)")->n;
        if ($beda > 0) {
            throw new RuntimeException("Isi backup tidak konsisten: $beda batch stok tidak sama dengan jumlah mutasinya.");
        }
        $t = DB::selectOne("SELECT COUNT(*) AS n, MAX(dibuat_pada) AS terakhir FROM `$db`.transaksi");

        return ['tabel' => $tabel($db)->count(), 'transaksi' => (int) $t->n, 'terakhir' => $t->terakhir];
    }

    /** @return array{string, string} nama backup dan alamat unduhannya */
    private function unduhTerbaru(): array
    {
        if (! $this->tujuan()) {
            throw new RuntimeException('BACKUP_TUJUAN belum diisi. Isi dulu, atau sebutkan berkas backup yang mau diuji.');
        }
        $daftar = $this->rclone(['lsf', $this->tujuan(), '--files-only', '--include', self::POLA], 'Daftar backup di tempat terpisah tidak bisa dibaca')->output();
        $nama = collect(explode("\n", trim($daftar)))->filter()->sort()->last() ?? throw new RuntimeException("Belum ada backup di {$this->tujuan()}.");
        $ke = tempnam(sys_get_temp_dir(), 'unduh-backup');
        $this->rclone(['copyto', $this->tujuan()."/$nama", $ke], "Backup $nama tidak bisa diunduh");

        return [$nama, $ke];
    }

    /** mysqldump menulis baris ini paling akhir; tanpa itu berkasnya terpotong. */
    private function lengkap(string $sql): bool
    {
        $f = fopen($sql, 'r');
        fseek($f, -min(200, filesize($sql)), SEEK_END);

        return str_contains((string) stream_get_contents($f), '-- Dump completed');
    }

    /** Kata sandi lewat berkas sementara, supaya tidak terlihat di daftar proses. */
    private function denganAkun(callable $f): void
    {
        $k = DB::connection()->getConfig();
        $berkas = tempnam(sys_get_temp_dir(), 'my'); // tempnam membuat berkas 0600
        $kutip = fn ($v) => '"'.addcslashes((string) $v, '"\\').'"';
        $isi = ['user' => $k['username'], 'password' => $k['password']] + (empty($k['unix_socket']) ? ['host' => $k['host'], 'port' => $k['port']] : ['socket' => $k['unix_socket']]);
        try {
            file_put_contents($berkas, "[client]\n".implode("\n", array_map(fn ($n, $v) => "$n=".$kutip($v), array_keys($isi), $isi))."\n");
            $f("--defaults-extra-file=$berkas");
        } finally {
            File::delete($berkas);
        }
    }

    private function rclone(array $perintah, string $pesan): ProcessResult
    {
        $konfig = config('tani99.backup.rclone_config');

        return $this->jalankan([config('tani99.backup.rclone'), ...$perintah, ...($konfig ? ['--config', $konfig] : [])], $pesan);
    }

    private function jalankan(array $perintah, string $pesan): ProcessResult
    {
        $r = Process::timeout(3600)->run($perintah);
        if ($r->failed()) {
            throw new RuntimeException("$pesan: ".trim($r->errorOutput() ?: $r->output()));
        }

        return $r;
    }

    private function tujuan(): string
    {
        return rtrim((string) config('tani99.backup.tujuan'), '/');
    }

    private function folder(): string
    {
        return storage_path('app/private/backup');
    }

    private function database(): string
    {
        return DB::connection()->getDatabaseName();
    }
}
