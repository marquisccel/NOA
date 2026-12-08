<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Di mode demo, akun contoh dipakai bergantian oleh banyak pengunjung. Mengubah email, kata sandi,
 * atau akun ABK pada akun itu akan mengunci pengunjung lain, jadi pengaturan tersebut dikunci.
 */
class TolakAkunDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (config('noa.demo') && $user && in_array($user->email, config('noa.akun_demo'), true)) {
            return redirect()->back(fallback: route('dashboard'))
                ->with('peringatan', 'Pengaturan akun dikunci pada akun demo supaya pengunjung lain tidak terkunci.');
        }

        return $next($request);
    }
}
