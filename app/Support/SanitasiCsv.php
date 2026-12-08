<?php

namespace App\Support;

/**
 * Mencegah injeksi rumus pada berkas CSV yang dibuka di Excel atau Sheets: sel teks yang diawali
 * = + - @ (atau tab dan enter) dianggap rumus oleh aplikasi lembar kerja. Sel seperti itu diberi awalan petik tunggal.
 * Angka dan satuan yang wajar ("-12,5", "+3", "5%", "1.234 kg") serta tanda strip tunggal tidak diubah.
 */
class SanitasiCsv
{
    public static function sel(mixed $nilai): mixed
    {
        if (! is_string($nilai) || $nilai === '') {
            return $nilai;
        }

        if (! preg_match('/^[=+\-@\t\r]/', $nilai)) {
            return $nilai;
        }

        if (in_array($nilai, ['-', '+'], true) || preg_match('/^[+-]\d[\d.,]*\s*(%|[A-Za-z\/]{0,12})$/u', $nilai)) {
            return $nilai;
        }

        return "'".$nilai;
    }

    /** @param  list<mixed>  $baris */
    public static function baris(array $baris): array
    {
        return array_map(self::sel(...), $baris);
    }
}
