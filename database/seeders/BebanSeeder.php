<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data besar untuk mengukur kinerja dan memperkirakan kapasitas (bukan untuk demo).
 *
 *   NOA_BEBAN_PETERNAK=200 NOA_BEBAN_KANDANG=5 NOA_BEBAN_SIKLUS=8 php artisan db:seed --class=BebanSeeder
 *
 * NOA_BEBAN_MULAI menggeser nomor akun (beban-N) supaya beberapa kali seed tidak bertabrakan.
 *
 * Membuat peternak beban-N@noa.test (kata sandi `password`), tiap peternak punya beberapa kandang, dan tiap kandang
 * punya riwayat periode yang sudah ditutup ditambah satu periode berjalan. Semua dimasukkan massal lewat SQL langsung
 * supaya ribuan baris selesai dalam hitungan detik. Jalankan hanya pada basis data pengujian, jangan pada data nyata.
 */
class BebanSeeder extends Seeder
{
    public function run(): void
    {
        $jumlahPeternak = (int) env('NOA_BEBAN_PETERNAK', 100);
        $mulai = (int) env('NOA_BEBAN_MULAI', 1);
        $kandangPer = (int) env('NOA_BEBAN_KANDANG', 4);
        $siklusPer = (int) env('NOA_BEBAN_SIKLUS', 6);
        $hariIni = CarbonImmutable::today();
        $sekarang = now();
        $sandi = Hash::make('password');
        mt_srand(7);

        for ($n = $mulai; $n < $mulai + $jumlahPeternak; $n++) {
            DB::transaction(function () use ($n, $kandangPer, $siklusPer, $hariIni, $sekarang, $sandi) {
                $idUser = DB::table('users')->insertGetId([
                    'name' => "Peternak Beban {$n}", 'email' => "beban-{$n}@noa.test", 'password' => $sandi, 'role' => 'peternak',
                    'aktif' => true, 'created_at' => $sekarang, 'updated_at' => $sekarang,
                ]);

                for ($k = 1; $k <= $kandangPer; $k++) {
                    $idKandang = DB::table('kandang')->insertGetId([
                        'user_id' => $idUser, 'nama_farm' => "Kandang {$n}-{$k}", 'alamat' => "Desa Uji {$n}, Kec. Uji, Kab. Uji",
                        'kapasitas' => 5000 + $k * 1000, 'created_at' => $sekarang, 'updated_at' => $sekarang,
                    ]);

                    for ($s = $siklusPer; $s >= 1; $s--) {
                        $this->siklus($idKandang, $hariIni->subDays($s * 45 - 10), $s === 1, $sekarang);
                    }
                }
            });
        }

        $this->command?->info("Selesai: {$jumlahPeternak} peternak x {$kandangPer} kandang x {$siklusPer} periode.");
    }

    private function siklus(int $idKandang, CarbonImmutable $masuk, bool $berjalan, $sekarang): void
    {
        $populasi = mt_rand(4000, 9000);
        $umur = $berjalan ? max(1, (int) $masuk->diffInDays(CarbonImmutable::today()) + 1) : 34;

        $idSiklus = DB::table('siklus')->insertGetId([
            'kandang_id' => $idKandang, 'tanggal_masuk' => $masuk->toDateString(), 'populasi' => $populasi,
            'strain_doc' => 'Cobb 500', 'jenis_pakan' => 'BR-1/BR-2', 'nama_ppl' => 'Rina', 'nama_inti' => 'PT Sumber Unggas',
            'bobot_sak_kg' => 50, 'status' => $berjalan ? 'berjalan' : 'ditutup_tanpa_rhpp',
            'tanggal_panen' => $berjalan ? null : $masuk->addDays($umur - 1)->toDateString(),
            'ditutup_pada' => $berjalan ? null : $masuk->addDays($umur + 5),
            'alasan_penutupan' => $berjalan ? null : 'RHPP tidak diterbitkan',
            'created_at' => $sekarang, 'updated_at' => $sekarang,
        ]);

        DB::table('kontrak_siklus')->insert(['siklus_id' => $idSiklus, 'harga_doc' => 6500, 'harga_pakan_sak' => 410000, 'harga_kontrak_ayam' => 19500, 'created_at' => $sekarang, 'updated_at' => $sekarang]);

        $standar = [];
        $recording = [];
        $hidup = $populasi;

        for ($d = 1; $d <= 35; $d++) {
            $standar[] = ['siklus_id' => $idSiklus, 'hari_ke' => $d, 'pakan_std_sak' => round($populasi * (12 + $d * 3.4) / 1000 / 50, 2), 'bobot_std_gram' => 42 + $d * 54,
                'fcr_std' => round(0.2 + $d * 0.042, 3), 'feed_intake_std_gram' => $d * 92, 'deplesi_std_persen' => round($d * 0.09, 2), 'created_at' => $sekarang, 'updated_at' => $sekarang];

            if ($d > $umur) {
                continue;
            }

            $mati = mt_rand(0, max(1, (int) ($populasi * 0.0015)));
            $afkir = $d > 3 ? mt_rand(0, 2) : 0;
            $hidup -= $mati + $afkir;
            $recording[] = [
                'siklus_id' => $idSiklus, 'tanggal' => $masuk->addDays($d - 1)->toDateString(), 'hari_ke' => $d,
                'pakan_masuk_sak' => $d % 7 === 1 ? 60 : 0, 'pakan_pakai_sak' => round($hidup * (12 + $d * 3.4) / 1000 / 50, 2),
                'mati' => $mati, 'afkir' => $afkir, 'sebab_afkir' => $afkir > 0 ? 'sakit' : null,
                'created_at' => $sekarang, 'updated_at' => $sekarang,
            ];
        }

        DB::table('standar_harian')->insert($standar);
        DB::table('recording_harian')->insert($recording);

        $sampling = [];
        foreach ([7, 14, 21, 28, 35] as $d) {
            if ($d <= $umur) {
                $sampling[] = ['siklus_id' => $idSiklus, 'tanggal' => $masuk->addDays($d - 1)->toDateString(), 'hari_ke' => $d, 'jumlah_sampel' => (int) ($hidup * 0.055),
                    'total_bobot_kg' => round($hidup * 0.055 * (42 + $d * 54) / 1000, 3), 'created_at' => $sekarang, 'updated_at' => $sekarang];
            }
        }
        if ($sampling) {
            DB::table('sampling_bobot')->insert($sampling);
        }

        DB::table('pemberian_ovk')->insert([
            ['siklus_id' => $idSiklus, 'tanggal' => $masuk->addDays(3)->toDateString(), 'jenis' => 'vaksin', 'nama_produk' => 'ND-IB', 'dosis' => '1 dosis/ekor', 'biaya' => 150000, 'created_at' => $sekarang, 'updated_at' => $sekarang],
        ]);

        if (! $berjalan) {
            $per = intdiv($hidup, 3);
            $panen = [];
            foreach ([32, 33, 34] as $i => $u) {
                $panen[] = ['siklus_id' => $idSiklus, 'tanggal' => $masuk->addDays($u - 1)->toDateString(), 'umur_hari' => $u, 'jumlah_ekor' => $i === 2 ? $hidup - 2 * $per : $per,
                    'tonase_kg' => round($per * 1.95, 2), 'nomor_btpa' => "BTPA-{$idSiklus}-{$u}", 'created_at' => $sekarang, 'updated_at' => $sekarang];
            }
            DB::table('panen')->insert($panen);
        }
    }
}
