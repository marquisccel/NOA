<?php

namespace Tests\Feature;

use App\Models\Kandang;
use App\Models\KontrakSiklus;
use App\Models\Panen;
use App\Models\PemberianOvk;
use App\Models\RecordingHarian;
use App\Models\Siklus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Jumlah query halaman utama tidak boleh bertambah menurut jumlah kandang atau periode milik satu peternak
 * (pola N+1). Peternak besar dengan puluhan kandang harus tetap mendapat halaman yang cepat.
 */
class SkalabilitasTest extends TestCase
{
    use RefreshDatabase;

    private function peternakDengan(int $kandang, int $siklusDipanenPerKandang): User
    {
        $u = User::factory()->create(['role' => User::ROLE_PETERNAK]);

        for ($k = 1; $k <= $kandang; $k++) {
            $kd = Kandang::create(['user_id' => $u->id, 'nama_farm' => "Farm {$k}", 'alamat' => 'Jl. Uji', 'kapasitas' => 6000]);

            for ($s = $siklusDipanenPerKandang; $s >= 1; $s--) {
                $masuk = now()->subDays(60 * $s + 40);
                $sk = Siklus::create(['kandang_id' => $kd->id, 'tanggal_masuk' => $masuk->toDateString(), 'populasi' => 5000, 'status' => Siklus::STATUS_BERJALAN, 'bobot_sak_kg' => 50]);
                KontrakSiklus::create(['siklus_id' => $sk->id, 'harga_doc' => 6500, 'harga_pakan_sak' => 410000, 'harga_kontrak_ayam' => 19500]);
                RecordingHarian::create(['siklus_id' => $sk->id, 'tanggal' => $masuk->toDateString(), 'hari_ke' => 1, 'pakan_masuk_sak' => 100, 'pakan_pakai_sak' => 10, 'mati' => 3, 'afkir' => 1]);
                PemberianOvk::create(['siklus_id' => $sk->id, 'tanggal' => $masuk->toDateString(), 'jenis' => 'vaksin', 'nama_produk' => 'ND', 'dosis' => '1', 'biaya' => 100000]);
                Panen::create(['siklus_id' => $sk->id, 'tanggal' => $masuk->copy()->addDays(33)->toDateString(), 'umur_hari' => 34, 'jumlah_ekor' => 4800, 'tonase_kg' => 9500, 'nomor_btpa' => "B-{$sk->id}"]);
                $sk->update(['status' => Siklus::STATUS_SELESAI, 'tanggal_panen' => $masuk->copy()->addDays(33)->toDateString(), 'ditutup_pada' => $masuk->copy()->addDays(40)]);
            }

            // Satu periode berjalan di tiap kandang: beban tambahan untuk "Perlu perhatian" di dashboard.
            $sk = Siklus::create(['kandang_id' => $kd->id, 'tanggal_masuk' => now()->subDays(12)->toDateString(), 'populasi' => 5000, 'status' => Siklus::STATUS_BERJALAN, 'bobot_sak_kg' => 50]);
            RecordingHarian::create(['siklus_id' => $sk->id, 'tanggal' => now()->subDays(11)->toDateString(), 'hari_ke' => 2, 'pakan_pakai_sak' => 5, 'mati' => 1, 'afkir' => 0]);
        }

        return $u;
    }

    private function hitungQuery(User $u, string $url): int
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $this->actingAs($u)->get($url)->assertOk();

        return $n;
    }

    public function test_performa_dan_dashboard_memakai_jumlah_query_tetap(): void
    {
        $kecil = $this->peternakDengan(2, 2);
        $besar = $this->peternakDengan(12, 5);

        foreach (['/performa?periode=semua', '/dashboard', '/kandang'] as $url) {
            $q1 = $this->hitungQuery($kecil, $url);
            $q2 = $this->hitungQuery($besar, $url);

            $this->assertLessThanOrEqual($q1 + 3, $q2, "{$url}: {$q1} query untuk akun kecil tetapi {$q2} untuk akun besar (pola N+1).");
            $this->assertLessThan(60, $q2, "{$url} memakai terlalu banyak query ({$q2}).");
        }
    }
}
