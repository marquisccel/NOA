<?php

namespace Tests\Feature;

use App\Models\Kandang;
use App\Models\PemberianOvk;
use App\Models\Panen;
use App\Models\RecordingHarian;
use App\Models\SamplingBobot;
use App\Models\Siklus;
use App\Models\User;
use Database\Seeders\SimulasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Penyapu: menelusuri SEMUA rute dengan data simulasi lengkap (semua status periode) untuk memastikan
 * tidak ada galat server (5xx) di halaman maupun kiriman kosong, dan bahwa peran atau pemilik yang salah
 * tidak pernah mendapat halaman atau mengubah data milik orang lain.
 */
class SapuBersihTest extends TestCase
{
    use RefreshDatabase;

    private User $peternak;

    private User $lain;

    private User $abk;

    /** Rute yang tidak ikut disapu: berefek samping di luar basis data atau butuh token. */
    private const LEWATI = [
        'logout', 'login', 'register', 'demo.masuk', 'demo.reset', 'verification.verify', 'verification.send',
        'password.store', 'password.email', 'password.reset', 'password.confirm', 'password.update', 'storage.local',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SimulasiSeeder::class);
        $this->peternak = User::where('email', 'simulasi@noa.test')->firstOrFail();
        $this->abk = User::where('email', 'abk.simulasi@noa.test')->firstOrFail();
        $this->lain = User::factory()->create(['role' => User::ROLE_PETERNAK]);
        Kandang::create(['user_id' => $this->lain->id, 'nama_farm' => 'Farm Orang Lain', 'alamat' => 'Jl. Lain', 'kapasitas' => 5000]);
    }

    /** @return list<array{0: string, 1: string, 2: string}> [metode, nama rute, url] */
    private function daftarUrl(): array
    {
        $siklusPerStatus = Siklus::whereIn('kandang_id', Kandang::where('user_id', $this->peternak->id)->pluck('id'))
            ->get()->groupBy('status')->map(fn ($g) => $g->first());
        $kandang = Kandang::where('user_id', $this->peternak->id)->get();

        $daftar = [];

        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            $nama = $route->getName();
            $uri = $route->uri();

            if (! $nama || in_array($nama, self::LEWATI, true) || str_starts_with($uri, '_') || str_starts_with($uri, 'storage') || $uri === 'up') {
                continue;
            }

            $params = $route->parameterNames();
            $metode = $route->methods()[0];

            if ($params === []) {
                $daftar[] = [$metode, $nama, '/'.ltrim($uri, '/')];

                continue;
            }

            foreach ($this->kombinasi($params, $siklusPerStatus, $kandang) as $nilai) {
                $daftar[] = [$metode, $nama, '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $nilai[$m[1]] ?? '0', $uri), '/')];
            }
        }

        return $daftar;
    }

    /** Nilai parameter yang masuk akal untuk rute ini; kosong bila ada parameter yang tidak dikenal. */
    private function kombinasi(array $params, $siklusPerStatus, $kandang): array
    {
        $hasil = [];
        $kenal = ['siklus', 'kandang', 'recording', 'sampling', 'panen', 'ovk', 'abk', 'hari', 'langkah', 'peran'];

        if (array_diff($params, $kenal)) {
            return [];
        }

        $sumber = in_array('kandang', $params, true) && ! in_array('siklus', $params, true) ? $kandang : $siklusPerStatus->values();

        foreach ($sumber as $induk) {
            $nilai = [];
            $siklus = $induk instanceof Siklus ? $induk : null;

            foreach ($params as $p) {
                $nilai[$p] = match ($p) {
                    'siklus' => $siklus?->id,
                    'kandang' => $induk instanceof Kandang ? $induk->id : $siklus?->kandang_id,
                    'recording' => $siklus ? RecordingHarian::where('siklus_id', $siklus->id)->value('id') : null,
                    'sampling' => $siklus ? SamplingBobot::where('siklus_id', $siklus->id)->value('id') : null,
                    'panen' => $siklus ? Panen::where('siklus_id', $siklus->id)->value('id') : null,
                    'ovk' => $siklus ? PemberianOvk::where('siklus_id', $siklus->id)->value('id') : null,
                    'abk' => $this->abk->id,
                    'hari' => 1,
                    'langkah' => 1,
                    default => null,
                };
            }

            if (in_array(null, $nilai, true)) {
                continue;
            }

            $hasil[] = $nilai;
        }

        return $hasil;
    }

    private function galat(array &$gagal, string $peran, string $metode, string $nama, string $url, $res): void
    {
        if ($res->getStatusCode() >= 500) {
            $gagal[] = "{$peran} {$metode} {$url} [{$nama}] -> {$res->getStatusCode()} ".mb_substr((string) ($res->exception?->getMessage() ?? ''), 0, 160);
        }
    }

    public function test_peternak_membuka_semua_halaman_tanpa_galat_server(): void
    {
        $gagal = [];

        foreach ($this->daftarUrl() as [$metode, $nama, $url]) {
            if ($metode !== 'GET') {
                continue;
            }

            $this->galat($gagal, 'peternak', $metode, $nama, $url, $this->actingAs($this->peternak)->get($url));
        }

        $this->assertSame([], $gagal, implode("\n", $gagal));
    }

    public function test_kiriman_kosong_tidak_pernah_menyebabkan_galat_server(): void
    {
        $gagal = [];

        foreach ($this->daftarUrl() as [$metode, $nama, $url]) {
            if ($metode === 'GET' || $metode === 'HEAD') {
                continue;
            }

            $res = $this->actingAs($this->peternak)->call($metode === 'PUT' || $metode === 'PATCH' || $metode === 'DELETE' ? $metode : 'POST', $url, []);
            $this->galat($gagal, 'peternak', $metode, $nama, $url, $res);
        }

        $this->assertSame([], $gagal, implode("\n", $gagal));
    }

    public function test_abk_hanya_dapat_halaman_catat_dan_tidak_pernah_galat(): void
    {
        $gagal = [];
        $bocor = [];
        $boleh = ['dashboard', 'recording.index', 'recording.create', 'recording.massal', 'recording.tersimpan', 'recording.edit', 'profile.edit', 'recording.csv'];

        foreach ($this->daftarUrl() as [$metode, $nama, $url]) {
            if ($metode !== 'GET') {
                continue;
            }

            $res = $this->actingAs($this->abk)->get($url);
            $this->galat($gagal, 'abk', $metode, $nama, $url, $res);

            if ($res->getStatusCode() === 200 && ! in_array($nama, $boleh, true) && ! in_array($nama, ['bantuan'], true)) {
                $bocor[] = "{$nama} {$url}";
            }
        }

        $this->assertSame([], $gagal, implode("\n", $gagal));
        $this->assertSame([], $bocor, "ABK mendapat halaman yang tidak seharusnya:\n".implode("\n", $bocor));
    }

    public function test_peternak_lain_tidak_pernah_mendapat_halaman_atau_mengubah_data_milik_orang_lain(): void
    {
        $gagal = [];
        $bocor = [];

        $tabel = ['kandang', 'siklus', 'recording_harian', 'sampling_bobot', 'pemberian_ovk', 'panen', 'rhpp', 'kontrak_siklus', 'users'];
        $hitung = fn () => collect($tabel)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $sebelum = $hitung();

        foreach ($this->daftarUrl() as [$metode, $nama, $url]) {
            // Hanya rute yang menunjuk data milik peternak A (bukan indeks atau halaman global).
            if (! preg_match('#/(\d+)(/|$)#', $url)) {
                continue;
            }

            $m = in_array($metode, ['GET', 'HEAD'], true) ? 'GET' : (in_array($metode, ['PUT', 'PATCH', 'DELETE'], true) ? $metode : 'POST');
            $res = $this->actingAs($this->lain)->call($m, $url, []);
            $this->galat($gagal, 'lain', $metode, $nama, $url, $res);

            if ($m === 'GET' && $res->getStatusCode() === 200 && $nama !== 'bantuan') {
                $bocor[] = "{$nama} {$url}";
            }
        }

        $this->assertSame([], $gagal, implode("\n", $gagal));
        $this->assertSame([], $bocor, "Peternak lain mendapat halaman milik orang lain:\n".implode("\n", $bocor));
        $this->assertSame($sebelum, $hitung(), 'Peternak lain mengubah jumlah data milik orang lain.');
    }

    public function test_tamu_selalu_diarahkan_ke_halaman_masuk(): void
    {
        $publik = ['login', 'register', 'password.request', 'password.selesai', 'password.reset', 'verification.notice', 'password.confirm'];
        $bocor = [];

        foreach ($this->daftarUrl() as [$metode, $nama, $url]) {
            if ($metode !== 'GET' || in_array($nama, $publik, true)) {
                continue;
            }

            $res = $this->get($url);

            if ($res->getStatusCode() !== 302 || ! str_contains((string) $res->headers->get('Location'), '/login')) {
                $bocor[] = "{$nama} {$url} -> {$res->getStatusCode()}";
            }
        }

        $this->assertSame([], $bocor, "Halaman terbuka untuk tamu:\n".implode("\n", $bocor));
    }
}
