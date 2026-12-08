<?php

namespace App\Services;

use App\Models\RecordingHarian;
use App\Models\Siklus;
use Illuminate\Support\Collection;

/**
 * Performa satu siklus versi peternak: deplesi, FCR, ABW, umur panen berbobot, IP, dan selisih populasi.
 * Siklus adalah entitas pusat; seluruh angka dihitung ulang dari recording dan panen, tidak disimpan.
 */
class RingkasanPerforma
{
    public function __construct(private PerformanceCalculator $calc) {}

    /**
     * Jumlah mati, afkir, dan pakan per siklus dalam satu query (untuk banyak siklus sekaligus).
     *
     * @param  iterable<Siklus>  $siklus
     * @return array<int, object>
     */
    public function agregatRecording(iterable $siklus): array
    {
        $ids = collect($siklus)->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        return RecordingHarian::whereIn('siklus_id', $ids)
            ->selectRaw('siklus_id, sum(mati) as mati, sum(afkir) as afkir, sum(pakan_pakai_sak) as pakan_pakai_sak, sum(pakan_masuk_sak) as pakan_masuk_sak')
            ->groupBy('siklus_id')
            ->toBase()->get()->keyBy('siklus_id')->all();
    }

    /**
     * Hitung banyak siklus dengan jumlah query tetap (tidak bertambah menurut jumlah siklus): panen dan kontrak dimuat
     * sekaligus, dan jumlah recording diagregasi dalam satu query.
     *
     * @param  Collection<int, Siklus>  $siklus
     * @return array<int, array<string, mixed>> id siklus => hasil hitung()
     */
    public function hitungBanyak(Collection $siklus): array
    {
        $siklus->loadMissing(['panen', 'kontrak']);
        $agregat = $this->agregatRecording($siklus);

        return $siklus->mapWithKeys(fn (Siklus $s) => [$s->id => $this->hitung($s, $agregat[$s->id] ?? (object) [])])->all();
    }

    /**
     * @param  object|null  $agregat  jumlah recording yang sudah dihitung (lihat agregatRecording); kosong berarti dihitung di sini
     * @return array<string, mixed>
     */
    public function hitung(Siklus $siklus, ?object $agregat = null): array
    {
        // Satu query agregat (sebelumnya empat SUM terpisah); nilai yang dihasilkan sama.
        $jumlah = $agregat ?? $siklus->recordings()
            ->selectRaw('sum(mati) as mati, sum(afkir) as afkir, sum(pakan_pakai_sak) as pakan_pakai_sak, sum(pakan_masuk_sak) as pakan_masuk_sak')
            ->toBase()->first();
        $mati = (int) ($jumlah->mati ?? 0);
        $afkir = (int) ($jumlah->afkir ?? 0);
        $pakanTerpakaiSak = (float) ($jumlah->pakan_pakai_sak ?? 0);
        $pakanMasukSak = (float) ($jumlah->pakan_masuk_sak ?? 0);

        $panen = $siklus->relationLoaded('panen')
            ? $siklus->panen->sortBy(fn ($p) => [$p->tanggal->timestamp, $p->id])->values()
            : $siklus->panen()->orderBy('tanggal')->orderBy('id')->get();
        $totalEkor = (int) $panen->sum('jumlah_ekor');
        $totalTonase = (float) $panen->sum('tonase_kg');

        // Pakan sisa/retur di akhir siklus mengurangi pakan terpakai agar FCR tidak melar.
        $returSak = (float) $siklus->pakan_retur_sak;
        $pakanBersihSak = $pakanTerpakaiSak - $returSak;
        $pakanBersihKg = $this->calc->sakKeKg($pakanBersihSak, (float) $siklus->bobot_sak_kg);

        $deplesiPersen = $this->calc->deplesiPersen($mati, $afkir, $siklus->populasi);
        $liveability = $this->calc->liveability($deplesiPersen);
        $abw = $this->calc->abw($totalTonase, $totalEkor);
        $umurPanen = $this->calc->umurPanenRataRata($panen->map(fn ($p) => ['jumlah_ekor' => $p->jumlah_ekor, 'umur_hari' => $p->umur_hari]));
        $fcr = $this->calc->fcr($pakanBersihKg, $totalTonase);

        $tanpaHarga = $siklus->kontrak?->harga_kontrak_ayam !== null ? 0 : $panen->filter(fn ($p) => $p->harga_per_kg === null)->count();

        return [
            'jumlah_tahap' => $panen->count(),
            'populasi' => $siklus->populasi,
            'mati' => $mati,
            'afkir' => $afkir,
            'deplesi' => $mati + $afkir,
            'deplesi_persen' => $deplesiPersen,
            'liveability' => $liveability,

            'pakan_masuk_sak' => $pakanMasukSak,
            'pakan_terpakai_sak' => $pakanTerpakaiSak,
            'pakan_retur_sak' => $returSak,
            'pakan_bersih_sak' => $pakanBersihSak,
            'pakan_bersih_kg' => $pakanBersihKg,

            'total_ekor' => $totalEkor,
            'total_tonase' => $totalTonase,
            'abw' => $abw,
            'umur_panen' => $umurPanen,
            // R10: FCR dan IP tidak dihitung sebelum ada catatan panen.
            'fcr' => $fcr,
            'ip' => $this->calc->indeksPerforma($liveability, $abw, $fcr, $umurPanen, $siklus->rumus_ip ?? PerformanceCalculator::RUMUS_IP_STANDAR),

            // R7: panen + deplesi harus sama dengan populasi awal; selisih ditandai, tidak dipaksa seimbang.
            'selisih_populasi' => $this->calc->selisihPopulasi($siklus->populasi, $totalEkor, $mati + $afkir),

            // Pendapatan = tonase x harga kontrak ayam; tahap yang punya harga sendiri memakai harganya.
            'pendapatan' => $panen->sum(fn ($p) => (float) $p->tonase_kg * (float) ($p->harga_per_kg ?? $siklus->kontrak?->harga_kontrak_ayam ?? 0)),
            'tahap_tanpa_harga' => $tanpaHarga,
            'tahap_tanpa_btpa' => $panen->filter(fn ($p) => blank($p->nomor_btpa))->count(),

            // Siklus yang dihentikan dini tetap dihitung dengan data yang ada tetapi tidak sebanding.
            'tidak_sebanding' => $siklus->status === Siklus::STATUS_DIHENTIKAN,
        ];
    }
}
