<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web: mencegah penyematan di situs lain (clickjacking), sniffing tipe berkas,
 * kebocoran alamat asal, dan membatasi sumber muatan lewat Content-Security-Policy.
 *
 * Alpine.js memakai evaluasi ekspresi dan halaman memuat skrip kecil sebaris (tema, tur), jadi skrip sebaris
 * dan eval masih diizinkan; yang ditutup adalah muatan dari luar, objek, base tag, bentuk kiriman, dan bingkai.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Server pengembangan Vite (public/hot) memuat dari alamat lain; CSP dilewati di sana.
        if (! file_exists(public_path('hot'))) {
            $h->set('Content-Security-Policy', $this->csp());
        }

        // Halaman setelah masuk memuat data kandang dan tidak boleh muncul lagi lewat tombol kembali setelah keluar.
        if ($request->user() && ! $h->has('Content-Disposition')) {
            $h->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function csp(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            'frame-src https://maps.google.com https://www.google.com',
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
