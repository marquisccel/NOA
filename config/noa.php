<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mode demo
    |--------------------------------------------------------------------------
    |
    | Bila aktif, halaman masuk menampilkan tombol "Coba demo" (masuk sebagai Plasma atau ABK contoh
    | tanpa mengetik sandi), banner mode demo, dan tombol untuk mengembalikan data contoh.
    | Akun demo memakai data dari SimulasiSeeder.
    |
    */
    'demo' => (bool) env('NOA_DEMO', false),

    'akun_demo' => [
        'plasma' => 'simulasi@noa.test',
        'abk' => 'abk.simulasi@noa.test',
    ],

    /*
    |--------------------------------------------------------------------------
    | Unggah berkas (foto BTPA dan lampiran RHPP)
    |--------------------------------------------------------------------------
    |
    | Penyimpanan serverless (misalnya Vercel) tidak menyimpan berkas secara permanen, jadi unggahan
    | dapat dinonaktifkan. Bila nonaktif, kolom unggah disembunyikan dan berkas yang terkirim diabaikan.
    |
    */
    'unggah' => (bool) env('NOA_UNGGAH', true),

    /*
    |--------------------------------------------------------------------------
    | Pendaftaran peternak baru
    |--------------------------------------------------------------------------
    |
    | Bila dimatikan (NOA_PENDAFTARAN=false), halaman dan rute pendaftaran mengembalikan 404 dan tautan "Daftar akun"
    | disembunyikan. Matikan sebelum surel sungguhan dan verifikasi email dikonfigurasi, atau bila akun hanya dibuat admin.
    |
    */
    'pendaftaran' => (bool) env('NOA_PENDAFTARAN', true),

    /*
    |--------------------------------------------------------------------------
    | Disk penyimpanan unggahan
    |--------------------------------------------------------------------------
    |
    | Foto BTPA dan lampiran RHPP disimpan di disk ini (privat, diakses lewat rute terotorisasi). Default `local`
    | cukup untuk satu server; untuk beberapa server atau wadah tanpa disk bersama, arahkan ke disk objek (mis. `s3`).
    |
    */
    'disk_unggah' => env('NOA_DISK_UNGGAH', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Proxy tepercaya
    |--------------------------------------------------------------------------
    |
    | `*` mempercayai semua proxy (benar bila seluruh lalu lintas lewat proxy/penyeimbang beban: Vercel, Render, Cloudflare).
    | Bila aplikasi bisa diakses langsung, isi daftar alamat proxy dipisah koma supaya header X-Forwarded-For tidak bisa dipalsukan.
    |
    */
    'proxy_tepercaya' => env('TRUSTED_PROXIES', '*'),

];
