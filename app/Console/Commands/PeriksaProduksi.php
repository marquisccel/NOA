<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Memeriksa konfigurasi sebelum penayangan: kunci aplikasi, mode produksi, alamat HTTPS, basis data dan migrasi,
 * sesi dan cache yang cocok untuk serverless, surel, pendaftaran, dan data demo.
 *
 *   php artisan noa:periksa
 *   DB_CONNECTION=pgsql DB_URL="postgresql://..." php artisan noa:periksa   (mengarah ke basis data Neon)
 *
 * Keluar dengan kode 1 bila ada yang GAGAL (peringatan tidak menggagalkan).
 */
class PeriksaProduksi extends Command
{
    protected $signature = 'noa:periksa {--produksi : Perlakukan sebagai penayangan produksi walau APP_ENV belum production}';

    protected $description = 'Periksa kesiapan konfigurasi sebelum penayangan.';

    private int $gagal = 0;

    private int $peringatan = 0;

    public function handle(): int
    {
        $produksi = $this->option('produksi') || app()->environment('production');

        $this->line('Pemeriksaan NOA ('.app()->environment().')');
        $this->newLine();

        $this->cek('APP_KEY terisi', filled(config('app.key')), 'Isi APP_KEY (php artisan key:generate --show).');
        $this->cek('APP_DEBUG mati', ! config('app.debug') || ! $produksi, 'Set APP_DEBUG=false di produksi (galat membocorkan detail).');
        $this->cek('Mode produksi (APP_ENV=production)', $produksi, 'Set APP_ENV=production supaya HTTPS dipaksa dan cookie sesi aman.', peringatan: true);
        $this->cek('APP_URL memakai HTTPS', str_starts_with((string) config('app.url'), 'https://') || ! $produksi, 'Isi APP_URL dengan alamat https:// yang sebenarnya.', peringatan: true);

        $this->basisData($produksi);

        $sesi = config('session.driver');
        $this->cek("Sesi memakai '{$sesi}'", $sesi !== 'cookie', 'Sesi cookie dibatasi 4 KB dan wizard periode baru (tabel standar) melewatinya, jadi pengguna terlempar keluar. Pakai SESSION_DRIVER=database atau redis.');
        $this->cek('Cookie sesi bertanda Secure', (bool) config('session.secure') || ! $produksi, 'Set SESSION_SECURE_COOKIE=true di produksi.');

        $cache = config('cache.default');
        $this->cek("Cache memakai '{$cache}'", $cache !== 'array' || ! $produksi, 'Cache array hilang di tiap permintaan serverless sehingga batas laju (login, demo) tidak bekerja. Pakai CACHE_STORE=database atau redis.', peringatan: true);

        $this->cek('Surel bukan "log"', ! in_array(config('mail.default'), ['log', 'array'], true) || ! $produksi, 'Lupa kata sandi tidak mengirim surel. Atur MAIL_MAILER (smtp, ses, ...) atau terima bahwa fitur itu belum jalan.', peringatan: true);

        $demo = (bool) config('noa.demo');
        $this->cek('Mode demo '.($demo ? 'AKTIF' : 'mati'), true, '');
        if ($demo) {
            $this->cek('Mode demo hanya untuk data contoh', ! $produksi || filled(config('noa.akun_demo.plasma')), '', peringatan: true);
            $this->info('  catatan: NOA_DEMO=true membuka akun contoh tanpa kata sandi. Jangan dipakai pada penayangan berisi data sungguhan.');
        }

        $this->info('  catatan: pendaftaran publik '.(config('noa.pendaftaran') ? 'TERBUKA (NOA_PENDAFTARAN=true)' : 'ditutup'));
        $this->info('  catatan: unggahan foto '.(config('noa.unggah') ? 'aktif, disk "'.config('noa.disk_unggah').'"' : 'dimatikan (NOA_UNGGAH=false)'));

        $this->newLine();
        $this->line("Hasil: {$this->gagal} gagal, {$this->peringatan} peringatan.");

        return $this->gagal > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function basisData(bool $produksi): void
    {
        try {
            DB::connection()->getPdo();
            $this->cek('Basis data terhubung ('.DB::connection()->getDriverName().')', true, '');
        } catch (Throwable $e) {
            $this->cek('Basis data terhubung', false, 'Tidak bisa terhubung: '.$e->getMessage());

            return;
        }

        try {
            /** @var Migrator $migrator */
            $migrator = app('migrator');
            $ada = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $berkas = array_keys($migrator->getMigrationFiles($migrator->paths() + [database_path('migrations')]));
            $tertunda = array_values(array_diff($berkas, $ada));
            $this->cek('Migrasi terbaru sudah dijalankan', $tertunda === [], 'Ada '.count($tertunda).' migrasi tertunda ('.implode(', ', array_slice($tertunda, 0, 3)).'). Jalankan php artisan migrate --force.');
        } catch (Throwable $e) {
            $this->cek('Status migrasi terbaca', false, $e->getMessage());
        }

        if (config('session.driver') === 'database') {
            $this->cek('Tabel sessions ada', Schema::hasTable(config('session.table', 'sessions')), 'Jalankan migrasi (tabel sesi dibuat oleh migrasi bawaan).');
        }

        if (config('cache.default') === 'database') {
            $this->cek('Tabel cache ada', Schema::hasTable('cache'), 'Jalankan migrasi (tabel cache dibuat oleh migrasi bawaan).');
        }

        if (config('noa.demo') && Schema::hasTable('users')) {
            $this->cek('Akun demo ada', User::where('email', config('noa.akun_demo.plasma'))->exists(), 'Jalankan php artisan noa:siapkan-demo (atau tekan tombol demo sekali).', peringatan: true);
        }
    }

    private function cek(string $nama, bool $lulus, string $saran, bool $peringatan = false): void
    {
        if ($lulus) {
            $this->line("  <info>ok</info>      {$nama}");

            return;
        }

        if ($peringatan) {
            $this->peringatan++;
            $this->line("  <comment>peringatan</comment> {$nama}");
        } else {
            $this->gagal++;
            $this->line("  <error> GAGAL </error> {$nama}");
        }

        if ($saran !== '') {
            $this->line("          {$saran}");
        }
    }
}
