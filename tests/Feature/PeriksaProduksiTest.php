<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Perintah noa:periksa harus menangkap konfigurasi penayangan yang salah sebelum pengguna menemukannya. */
class PeriksaProduksiTest extends TestCase
{
    use RefreshDatabase;

    private function konfigurasiBaik(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.debug' => false, 'app.url' => 'https://noa.contoh.id',
            'session.driver' => 'database', 'session.secure' => true, 'cache.default' => 'database', 'mail.default' => 'smtp',
            'noa.demo' => false,
        ]);
    }

    public function test_konfigurasi_produksi_yang_baik_lulus(): void
    {
        $this->konfigurasiBaik();

        $this->artisan('noa:periksa', ['--produksi' => true])->expectsOutputToContain('0 gagal, 0 peringatan')->assertSuccessful();
    }

    public function test_sesi_cookie_digagalkan_karena_wizard_melewati_batas_4_kb(): void
    {
        $this->konfigurasiBaik();
        config(['session.driver' => 'cookie']);

        $this->artisan('noa:periksa', ['--produksi' => true])->expectsOutputToContain('Sesi cookie dibatasi 4 KB')->assertFailed();
    }

    public function test_debug_hidup_di_produksi_digagalkan(): void
    {
        $this->konfigurasiBaik();
        config(['app.debug' => true]);

        $this->artisan('noa:periksa', ['--produksi' => true])->expectsOutputToContain('APP_DEBUG')->assertFailed();
    }

    public function test_cache_array_dan_surel_log_hanya_peringatan(): void
    {
        $this->konfigurasiBaik();
        config(['cache.default' => 'array', 'mail.default' => 'log']);

        $this->artisan('noa:periksa', ['--produksi' => true])->expectsOutputToContain('2 peringatan')->assertSuccessful();
    }

    public function test_tabel_sesi_yang_belum_ada_dilaporkan(): void
    {
        $this->konfigurasiBaik();
        \Illuminate\Support\Facades\Schema::drop('sessions');

        $this->artisan('noa:periksa', ['--produksi' => true])->expectsOutputToContain('Tabel sessions ada')->assertFailed();
    }
}
