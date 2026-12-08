<?php

namespace App\Providers;

use App\Models\Panen;
use App\Models\PemberianOvk;
use App\Models\RecordingHarian;
use App\Models\SamplingBobot;
use App\Models\Siklus;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Memo nomor siklus per request (lihat Siklus::nomorMap).
        $this->app->scoped('siklus.nomor', fn () => new \ArrayObject);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Syarat kata sandi: minimal 8 karakter, memuat huruf dan angka. Berlaku di pendaftaran,
        // atur ulang, ganti kata sandi, dan pembuatan akun ABK; daftar syarat di layar mengikuti ini.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Memo nomor siklus hanya berlaku dalam satu request.
        Event::listen(RequestHandled::class, fn () => $this->app->make('siklus.nomor')->exchangeArray([]));

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        $proxy = (string) config('noa.proxy_tepercaya', '*');
        TrustProxies::at($proxy === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxy)))));

        // Batas laju untuk seluruh halaman setelah masuk: per akun (atau per alamat untuk tamu). Cukup longgar untuk
        // pemakaian normal, tetapi menghentikan skrip yang menyapu atau membanjiri aplikasi.
        RateLimiter::for('aplikasi', fn (Request $request) => Limit::perMinute(300)->by($request->user()?->id ?: $request->ip()));

        // Tautan lama ke data yang induknya sudah dihapus (kandang atau periode) harus 404, bukan galat server.
        Route::bind('siklus', fn ($nilai) => Siklus::whereHas('kandang')->findOrFail($nilai));

        foreach (['recording' => RecordingHarian::class, 'sampling' => SamplingBobot::class, 'ovk' => PemberianOvk::class, 'panen' => Panen::class] as $nama => $model) {
            Route::bind($nama, fn ($nilai) => $model::whereHas('siklus', fn ($q) => $q->whereHas('kandang'))->findOrFail($nilai));
        }
    }
}
