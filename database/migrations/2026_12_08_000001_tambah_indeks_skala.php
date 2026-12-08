<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indeks untuk pola akses yang dipakai di tiap halaman. PostgreSQL tidak otomatis mengindeks kolom kunci asing, jadi
 * tanpa ini daftar kandang per peternak, riwayat periode per kandang, dan daftar ABK per peternak memindai seluruh tabel
 * dan melambat seiring bertambahnya pengguna.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS kandang_user_id_idx ON kandang (user_id) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS siklus_kandang_masuk_idx ON siklus (kandang_id, tanggal_masuk) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS users_peternak_id_idx ON users (peternak_id) WHERE peternak_id IS NOT NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS users_siklus_id_idx ON users (siklus_id) WHERE siklus_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS kandang_user_id_idx');
        DB::statement('DROP INDEX IF EXISTS siklus_kandang_masuk_idx');
        DB::statement('DROP INDEX IF EXISTS users_peternak_id_idx');
        DB::statement('DROP INDEX IF EXISTS users_siklus_id_idx');
    }
};
