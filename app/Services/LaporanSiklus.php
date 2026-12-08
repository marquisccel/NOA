<?php

namespace App\Services;

use App\Models\Siklus;

/**
 * Biaya produksi (F7.1) dan data grafik bobot dan deplesi (F7.2) satu siklus.
 */
class LaporanSiklus
{
    public function __construct(
        private RingkasanPerforma $performa,
        private RingkasanRecording $recording,
    ) {}

    /**
     * Biaya produksi = DOC + pakan tertagih (seluruh pakan masuk dari inti, tagihan sapronak) + OVK.
     * Komponen yang harganya belum diisi di kontrak bernilai null dan membuat total ditandai tidak lengkap.
     *
     * @param  array<string, mixed>|null  $p  hasil RingkasanPerforma::hitung bila sudah ada
     * @return array<string, mixed>
     */
    public function biaya(Siklus $siklus, ?array $p = null, ?float $ovkTotal = null): array
    {
        $p ??= $this->performa->hitung($siklus);
        $kontrak = $siklus->kontrak;

        $doc = $kontrak?->harga_doc !== null ? (float) $kontrak->harga_doc * $siklus->populasi : null;
        $pakan = $kontrak?->harga_pakan_sak !== null ? (float) $kontrak->harga_pakan_sak * $p['pakan_masuk_sak'] : null;
        $ovk = $ovkTotal ?? (float) $siklus->pemberianOvk()->sum('biaya');

        $lengkap = $doc !== null && $pakan !== null;
        $total = ($doc ?? 0) + ($pakan ?? 0) + $ovk;

        return [
            'doc_dasar' => $kontrak?->harga_doc !== null ? $siklus->populasi.' ekor × Rp '.\App\Support\Format::angka($kontrak->harga_doc, 0) : null,
            'pakan_dasar' => $kontrak?->harga_pakan_sak !== null ? \App\Support\Format::angka($p['pakan_masuk_sak'], 0).' sak × Rp '.\App\Support\Format::angka($kontrak->harga_pakan_sak, 0) : null,
            'doc' => $doc,
            'pakan' => $pakan,
            'ovk' => $ovk,
            'total' => $total,
            'lengkap' => $lengkap,
            'per_kg' => $p['total_tonase'] > 0 ? $total / $p['total_tonase'] : null,
            'per_ekor' => $p['total_ekor'] > 0 ? $total / $p['total_ekor'] : null,
            // Margin kasar sebelum bonus dan biaya operasional lain (listrik, tenaga kerja, sekam).
            'margin_kasar' => $lengkap && $p['jumlah_tahap'] > 0 ? $p['pendapatan'] - $total : null,
        ];
    }

    /**
     * Total biaya OVK per siklus dalam satu query.
     *
     * @param  list<int>  $siklusIds
     * @return array<int, float>
     */
    public function ovkPerSiklus(array $siklusIds): array
    {
        if ($siklusIds === []) {
            return [];
        }

        return \App\Models\PemberianOvk::whereIn('siklus_id', $siklusIds)->selectRaw('siklus_id, sum(biaya) as total')->groupBy('siklus_id')
            ->toBase()->pluck('total', 'siklus_id')->map(fn ($n) => (float) $n)->all();
    }

    /**
     * Seri per hari umur untuk grafik: bobot aktual, bobot standar, dan deplesi kumulatif.
     *
     * @return array{labels: list<int>, bobot: list<float|null>, bobot_standar: list<float|null>, deplesi: list<float|null>}
     */
    public function grafik(Siklus $siklus): array
    {
        $baris = $this->recording->baris(
            $siklus,
            $siklus->recordings()->orderBy('hari_ke')->get(),
            $siklus->standarHarian()->get(),
            collect(),
            $siklus->samplings()->get(),
        );

        $standar = $siklus->standarHarian()->orderBy('hari_ke')->pluck('bobot_std_gram', 'hari_ke');
        $akhir = max($baris ? array_key_last($baris) : 0, $standar->keys()->max() ?? 0);

        $out = ['labels' => [], 'bobot' => [], 'bobot_standar' => [], 'deplesi' => [], 'deplesi_standar' => []];
        $deplesiStd = $siklus->standarHarian()->pluck('deplesi_std_persen', 'hari_ke');
        for ($hari = 1; $hari <= $akhir; $hari++) {
            $b = $baris[$hari] ?? null;
            $out['labels'][] = $hari;
            $out['bobot'][] = $b && $b['bobot_gram'] !== null ? round($b['bobot_gram'], 2) : null;
            $out['bobot_standar'][] = $standar->has($hari) ? round((float) $standar[$hari], 2) : null;
            $out['deplesi'][] = $b ? round($b['deplesi_kum_persen'], 2) : null;
            $out['deplesi_standar'][] = $deplesiStd->get($hari) !== null ? round((float) $deplesiStd[$hari], 2) : null;
        }

        return $out;
    }
}
