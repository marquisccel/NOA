<?php

namespace Tests\Feature;

use App\Models\Kandang;
use App\Models\RecordingHarian;
use App\Models\SamplingBobot;
use App\Models\Siklus;
use App\Models\User;
use App\Support\SanitasiCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pengerasan keamanan untuk produksi: header, batas laju, kunci akun demo, injeksi CSV, tautan basi. */
class KeamananProduksiTest extends TestCase
{
    use RefreshDatabase;

    private function peternak(): User
    {
        return User::factory()->create(['role' => User::ROLE_PETERNAK]);
    }

    private function siklus(User $u, array $atribut = []): Siklus
    {
        $k = Kandang::create(['user_id' => $u->id, 'nama_farm' => 'Farm Uji', 'alamat' => 'Jl. Uji', 'kapasitas' => 5000]);

        return Siklus::create($atribut + ['kandang_id' => $k->id, 'tanggal_masuk' => now()->subDays(10)->toDateString(), 'populasi' => 3000, 'status' => Siklus::STATUS_BERJALAN, 'bobot_sak_kg' => 50]);
    }

    public function test_header_keamanan_terpasang_di_halaman_masuk_dan_halaman_dalam(): void
    {
        foreach ([$this->get('/login'), $this->actingAs($this->peternak())->get('/dashboard')] as $res) {
            $res->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("frame-ancestors 'none'", $res->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("object-src 'none'", $res->headers->get('Content-Security-Policy'));
        }
    }

    public function test_halaman_setelah_masuk_tidak_boleh_disimpan_cache(): void
    {
        $this->actingAs($this->peternak())->get('/dashboard')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_hsts_hanya_pada_koneksi_aman(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_pendaftaran_bisa_dimatikan(): void
    {
        config(['noa.pendaftaran' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@noa.test', 'password' => 'abc12345', 'password_confirmation' => 'abc12345'])->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'x@noa.test']);
        $this->get('/login')->assertDontSee('Daftar akun');

        config(['noa.pendaftaran' => true]);
        $this->get('/register')->assertOk();
        $this->get('/login')->assertSee('Daftar akun');
    }

    public function test_pendaftaran_dan_lupa_sandi_dibatasi_lajunya(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "tidak{$i}@noa.test"])->assertStatus(302);
        }
        $this->post('/forgot-password', ['email' => 'lagi@noa.test'])->assertStatus(429);
    }

    public function test_akun_demo_tidak_bisa_mengubah_email_sandi_atau_abk(): void
    {
        config(['noa.demo' => true, 'noa.akun_demo' => ['plasma' => 'demo@noa.test', 'abk' => 'abk.demo@noa.test']]);
        $demo = User::factory()->create(['email' => 'demo@noa.test', 'role' => User::ROLE_PETERNAK]);

        $this->actingAs($demo)->patch('/profile', ['name' => 'Peretas', 'email' => 'peretas@noa.test'])
            ->assertRedirect()->assertSessionHas('peringatan');
        $this->assertSame('demo@noa.test', $demo->fresh()->email);

        $this->actingAs($demo)->put('/password', ['current_password' => 'password', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertRedirect()->assertSessionHas('peringatan');

        $this->actingAs($demo)->post('/abk', ['name' => 'Spam', 'email' => 'spam@noa.test'])->assertRedirect()->assertSessionHas('peringatan');
        $this->assertDatabaseMissing('users', ['email' => 'spam@noa.test']);

        // Akun biasa tetap bisa mengubah profilnya saat mode demo hidup.
        $biasa = $this->peternak();
        $this->actingAs($biasa)->patch('/profile', ['name' => 'Nama Baru', 'email' => $biasa->email])->assertRedirect(route('profile.edit'));
        $this->assertSame('Nama Baru', $biasa->fresh()->name);
    }

    public function test_pengembalian_data_demo_dibatasi_laju(): void
    {
        config(['noa.demo' => true, 'noa.akun_demo' => ['plasma' => 'demo@noa.test', 'abk' => 'abk.demo@noa.test']]);
        $demo = User::factory()->create(['email' => 'demo@noa.test', 'role' => User::ROLE_PETERNAK]);

        $rute = collect(app('router')->getRoutes()->getRoutesByName())->get('demo.reset');
        $this->assertContains('throttle:3,1', $rute->gatherMiddleware());
    }

    public function test_sel_csv_yang_berawalan_rumus_dinetralkan(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://jahat\")", SanitasiCsv::sel('=HYPERLINK("http://jahat")'));
        $this->assertSame("'@SUM(A1)", SanitasiCsv::sel('@SUM(A1)'));
        $this->assertSame("'+cmd|' /C calc'!A0", SanitasiCsv::sel("+cmd|' /C calc'!A0"));
        $this->assertSame("'-2+3+cmd", SanitasiCsv::sel('-2+3+cmd'));
        // Angka wajar, satuan, penanda kosong, dan teks biasa tidak berubah.
        foreach (['-12,5', '+3', '-0,5%', '1.234 kg', '-', 'Kandang A', 12, null, 3.5, ''] as $aman) {
            $this->assertSame($aman, SanitasiCsv::sel($aman));
        }
    }

    public function test_unduhan_csv_menetralkan_nama_farm_berbahaya(): void
    {
        $u = $this->peternak();
        $s = $this->siklus($u);
        $s->kandang->update(['nama_farm' => '=1+1']);
        RecordingHarian::create(['siklus_id' => $s->id, 'tanggal' => now()->subDays(9)->toDateString(), 'hari_ke' => 2, 'pakan_pakai_sak' => 5, 'mati' => 1, 'afkir' => 0]);

        $isi = $this->actingAs($u)->get(route('laporan.csv', $s))->assertOk()->streamedContent();
        $this->assertStringNotContainsString(",=1+1", $isi);
        $this->assertStringContainsString("'=1+1", $isi);
    }

    public function test_tautan_lama_ke_data_yang_induknya_dihapus_menghasilkan_404_bukan_500(): void
    {
        $u = $this->peternak();
        $s = $this->siklus($u);
        $sampling = SamplingBobot::create(['siklus_id' => $s->id, 'tanggal' => now()->subDays(5)->toDateString(), 'hari_ke' => 6, 'jumlah_sampel' => 100, 'total_bobot_kg' => 50]);
        $rec = RecordingHarian::create(['siklus_id' => $s->id, 'tanggal' => now()->subDays(9)->toDateString(), 'hari_ke' => 2, 'pakan_pakai_sak' => 5, 'mati' => 0, 'afkir' => 0]);

        $this->actingAs($u)->get(route('sampling.edit', $sampling))->assertOk();

        $s->delete();

        $this->actingAs($u)->get(route('sampling.edit', $sampling))->assertNotFound();
        $this->actingAs($u)->delete(route('sampling.destroy', $sampling))->assertNotFound();
        $this->actingAs($u)->get(route('recording.edit', $rec))->assertNotFound();
        $this->actingAs($u)->get(route('siklus.show', $s))->assertNotFound();
    }

    public function test_periode_milik_kandang_yang_dihapus_tidak_bisa_dibuka(): void
    {
        $u = $this->peternak();
        $s = $this->siklus($u, ['status' => Siklus::STATUS_SELESAI]);
        $s->kandang->delete();

        $this->actingAs($u)->get(route('siklus.show', $s))->assertNotFound();
        $this->actingAs($u)->get(route('recording.index', $s))->assertNotFound();
    }

    public function test_penulisan_ganda_yang_ditolak_indeks_unik_menjadi_pesan_ramah(): void
    {
        $u = $this->peternak();
        $s = $this->siklus($u);
        $tgl = now()->subDays(5)->toDateString();
        $data = ['siklus_id' => $s->id, 'tanggal' => $tgl, 'hari_ke' => 6, 'pakan_pakai_sak' => 5, 'mati' => 0, 'afkir' => 0];
        RecordingHarian::create($data);

        // Meniru dua permintaan bersamaan yang lolos validasi: indeks basis data menolak yang kedua.
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_uji-ganda', fn () => RecordingHarian::create($data));

        $this->actingAs($u)->from('/dashboard')->post('/_uji-ganda')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('peringatan');
    }
}
