# Kesiapan produksi dan perencanaan skala

Dokumen ini merangkum audit terakhir (8 Desember 2026), apa yang diperbaiki, apa yang masih menjadi batas, cara menjalankan NOA di produksi, dan perkiraan kapasitas untuk banyak pengguna dengan banyak kandang. Angka kinerja diukur sendiri dengan data besar (bukan perkiraan kosong); cara mengulanginya ada di bagian 7.

## 1. Hasil audit dan perbaikan

### Keamanan

| Temuan | Risiko | Perbaikan |
|---|---|---|
| 21 advisory pada Laravel 13.40 dan Symfony (validasi, TrustProxies, Blade, URL bertanda tangan, mailer) dan 1 pada `ws` (npm) | Beberapa berat (DoS lewat validasi angka), sebagian XSS dan penyalahgunaan header | `laravel/framework` 13.45 dan `symfony/*` terbaru; `npm audit fix`. `composer audit` dan `npm audit`: bersih |
| Tanpa header keamanan | Clickjacking, sniffing tipe berkas, muatan dari luar | `HeaderKeamanan`: CSP (tanpa objek, tanpa `base`, kiriman form hanya ke diri sendiri, tidak bisa disematkan), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS di HTTPS |
| Halaman setelah masuk bisa muncul lewat tombol kembali setelah keluar | Data kandang terlihat di komputer bersama | `Cache-Control: no-store, private` untuk pengguna masuk |
| Pendaftaran, lupa/atur ulang sandi, konfirmasi sandi, dan demo tanpa batas laju | Brute force, spam akun, banjir surel, pengosongan data demo berulang | Batas laju per rute; `demo.reset` 3 per menit; seluruh halaman setelah masuk 300 per menit per akun |
| Akun demo dipakai bergantian dan bisa mengubah email, sandi, atau membuat akun ABK | Pengunjung saling mengunci, akun spam | `TolakAkunDemo` pada profil, sandi, dan semua penulisan akun ABK |
| Pendaftaran publik selalu terbuka | Akun spam di produksi sebelum surel dan verifikasi siap | `NOA_PENDAFTARAN=false` mengembalikan 404 dan menyembunyikan tautan |
| CSV berisi nama yang diawali `=`, `+`, `-`, `@` | Injeksi rumus saat dibuka di Excel/Sheets | `SanitasiCsv` menetralkan sel berbahaya; angka dan satuan wajar tidak berubah |
| Tautan lama ke data yang induknya dihapus (mis. `/sampling/64/edit` setelah periode dihapus) | Galat 500 | Route binding memeriksa induk; hasilnya 404 |
| Dua permintaan bersamaan menulis data unik yang sama | Galat 500 mentah | Pelanggaran indeks unik menjadi pesan ramah, data tidak ganda |
| Cookie sesi tidak otomatis `Secure` di produksi | Cookie bisa lewat HTTP | `SESSION_SECURE_COOKIE` bawaan true di produksi |
| `trustProxies('*')` tetap | Pemalsuan IP bila diakses langsung tanpa proxy | `TRUSTED_PROXIES` dapat diatur |

Yang sudah baik sejak awal dan diverifikasi ulang oleh tes penyapu: tiap halaman data memakai Policy; ABK tidak mendapat satu pun halaman komersial; peternak lain tidak mendapat atau mengubah data orang lain (diuji pada seluruh 113 rute dengan data lengkap); tamu selalu diarahkan ke halaman masuk; unggahan divalidasi jenis dan ukuran, disimpan privat dengan nama acak, dan diberi `nosniff`; password di-hash; token CSRF di semua form; keluaran Blade di-escape.

### Logika dan bug

- Tes penyapu (`SapuBersihTest`) menelusuri **semua rute** dengan data simulasi lengkap (semua status periode) sebagai peternak, ABK, peternak lain, dan tamu, termasuk kiriman kosong ke setiap rute penulisan. Temuan: 32 respons 500 pada tautan basi ke sampling, OVK, dan panen yang induknya dihapus. Sudah diperbaiki dan dijaga tes.
- Tampilan: dua `<h1>` di semua halaman periode diperbaiki menjadi satu; tombol tema diberi nama tetap untuk pembaca layar. Penelusuran 100+ halaman (label isian, `alt`, id ganda, tombol tanpa nama, `lang`, `title`) tidak menemukan masalah lain.
- Tanda tangan penulisan AI di berkas, tampilan, dan dokumen: karakter garis kotak, tanda hubung panjang, tanda kutip lengkung, panah, dan simbol dekoratif diganti dengan tanda biasa. Titik tengah (`·`) tetap dipakai sebagai pemisah di UI karena itu pilihan tipografi, bukan hiasan.

### Skala

| Temuan | Sebelum | Sesudah |
|---|---|---|
| Halaman **Performa**: N+1 (hitung per periode, tiga kali) | 320 periode: **1.420 query, 4,3 detik** | **12 query, 0,8 detik** (sisanya render HTML 400 KB); jumlah query tetap berapa pun periodenya |
| **Dashboard** untuk 40 kandang berjalan: "Perlu perhatian" menghitung tiap periode sendiri | 170 query, 0,8 detik | 13 query |
| Tanggal panen disaring di PHP setelah memuat semua periode | Memuat semua periode peternak | Disaring di SQL |
| Tanpa indeks pada `kandang.user_id`, `siklus(kandang_id, tanggal_masuk)`, `users.peternak_id`, `users.siklus_id` | Pindai tabel penuh | Migrasi `tambah_indeks_skala` |
| Disk unggahan tertanam `local` | Tidak bisa dipakai beberapa server | `NOA_DISK_UNGGAH` |

Regresinya dijaga `SkalabilitasTest`: jumlah query Performa, Dashboard, dan Kandang untuk akun besar tidak boleh melebihi akun kecil.

### Penayangan Vercel (portofolio)

Pemeriksaan konfigurasi untuk Vercel menemukan dua masalah yang sudah diperbaiki di `vercel.json`:

- **Sesi cookie merusak wizard periode baru.** Tabel standar harian disimpan di sesi dan membuat cookie terenkripsi ±9 KB, di atas batas 4 KB; peramban membuangnya dan pengguna terlempar keluar di langkah 4. Sekarang sesi dan cache di basis data Neon.
- **Cache array tidak menahan batas laju.** Di serverless setiap permintaan memulai dari nol, jadi batas percobaan login dan demo tidak bekerja. Sekarang cache di basis data.

Perintah `php artisan noa:periksa --produksi` memeriksa semua ini (kunci aplikasi, mode produksi, HTTPS, migrasi tertunda, tabel sesi/cache, sesi cookie, cache array, surel, mode demo) dan keluar dengan kode 1 bila ada yang gagal. Langkah penayangan ulang ada di [DEPLOY.md](DEPLOY.md).

## 2. Batas yang masih ada (jujur)

| Hal | Dampak | Yang diperlukan |
|---|---|---|
| Surel sungguhan belum dikonfigurasi (`MAIL_MAILER=log` di pengembangan) dan akun tidak diverifikasi emailnya | Lupa kata sandi tidak jalan; akun dengan email salah/orang lain | SMTP/layanan surel, lalu aktifkan `MustVerifyEmail` (atau tutup pendaftaran) |
| Cadangan data otomatis belum ada | Kehilangan data bila server atau basis data rusak | Bagian 5 |
| Pemantauan galat dan ketersediaan belum ada | Masalah baru diketahui dari laporan pengguna | Sentry (galat) dan pemantau uptime; endpoint `/up` sudah ada |
| CSP masih mengizinkan skrip sebaris dan `eval` | Perlindungan XSS lewat CSP terbatas | Alpine membutuhkannya; ganti ke build CSP-compatible Alpine bila kelak diperlukan |
| Model memakai `$guarded = []` | Aman selama semua penulisan lewat `validated()` (sudah begitu) | Perketat dengan `$fillable` bila tim bertambah |
| Tanpa otentikasi dua langkah dan tanpa log audit perubahan | Akun yang bocor tidak punya lapisan kedua; riwayat perubahan baris tidak ada | Fitur lanjutan (lihat PRD, Lampiran A) |
| Foto BTPA/lampiran tidak diperkecil saat unggah | Penyimpanan membengkak (bagian 4) | Perkecil sisi klien atau server; disk objek |
| Penayangan Vercel dengan runtime PHP komunitas belum diuji | Demo daring bisa gagal | Render/Docker sebagai cadangan; uji sebelum presentasi |
| Pendaftaran terbuka sebagai bawaan (`NOA_PENDAFTARAN=true`) | Spam | Matikan di produksi sampai verifikasi email aktif |
| Belum ada kebijakan privasi dan cara menghapus akun/data | Kewajiban UU PDP bila dipakai pengguna nyata | Dokumen kebijakan dan prosedur hapus |

## 3. Daftar periksa sebelum go-live

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` diisi, `APP_URL` HTTPS (lihat `.env.production.example`).
2. HTTPS aktif (sertifikat otomatis di penyedia atau Let's Encrypt); HSTS sudah dikirim aplikasi.
3. Pengguna basis data khusus aplikasi (bukan superuser); `DB_SSLMODE=require` bila lewat jaringan.
4. Sesi, cache, antrean di Redis (`SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`).
5. Surel SMTP diuji dengan "lupa kata sandi"; putuskan: pendaftaran ditutup, atau verifikasi email aktif.
6. `NOA_DEMO=false`.
7. Cadangan harian aktif dan **pemulihan sudah dicoba sekali** (bagian 5).
8. Pemantauan: Sentry atau serupa, pemantau uptime ke `/up`.
9. Pada rilis: `php artisan migrate --force` dijalankan **sekali** (langkah rilis), bukan di setiap instance; lalu `php artisan config:cache route:cache view:cache event:cache`.
10. Antrean: proses `php artisan queue:work --tries=3 --max-time=3600` diawasi (supervisor/systemd) bila ada pekerjaan antre.
11. Kebijakan privasi dan persetujuan pengguna dipublikasikan.

Konfigurasi PHP yang disarankan: `opcache.enable=1`, `opcache.validate_timestamps=0` (di wadah), `expose_php=Off`, `memory_limit=256M`, `upload_max_filesize=6M`, `post_max_size=8M`.

## 4. Perkiraan kapasitas

### Asumsi per peternak aktif

- 3 kandang, 6 periode per kandang per tahun, jadi 18 periode per tahun.
- Satu periode memuat ±35 catatan harian, 5 sampling, 8 OVK, 3 panen, 35 baris standar: ±90 baris, sekitar **15 KB** di basis data (terukur: 41 MB untuk 101 peternak dengan 2.720 periode).
- Aktivitas: 10 halaman dibuka dan 5 penulisan per peternak per hari; 60% terjadi pada jam 17.00 sampai 20.00 (setelah tutup kandang).

### Keluaran

| Peternak aktif | Data basis data per tahun | Foto/lampiran per tahun (bila semua diunggah, ±1,5 MB) | Permintaan puncak | Server aplikasi | Basis data |
|---|---|---|---|---|---|
| 100 | 30 MB | 80 GB | < 3 per detik | 1 instance (1 vCPU, 1 GB) | PostgreSQL kecil (1 GB) |
| 1.000 | 300 MB | 800 GB | ±8 per detik | 1 instance (2 vCPU, 2 GB), 4 worker PHP | 2 vCPU, 4 GB |
| 10.000 | 3 GB | 8 TB | ±80 per detik | 3 instance (2 vCPU, 4 GB, 8 worker) di belakang penyeimbang beban | 4 vCPU, 16 GB, pgBouncer, replika baca |
| 100.000 | 30 GB | 80 TB | ±800 per detik | otomatis berskala (10+ instance) | klaster dengan replika baca; partisi `recording_harian` per tahun |

Dasar hitungan: satu halaman memakan 40 sampai 200 ms CPU PHP (terukur), jadi satu worker PHP melayani ±10 permintaan per detik. Puncak = pengguna × 15 aksi × 60% ÷ 3 jam ÷ 3.600 × faktor lonjakan 4. Jumlah query tiap halaman 4 sampai 19 (konstan terhadap ukuran akun), jadi basis data bukan penghambat sampai puluhan ribu pengguna.

**Penghambat sebenarnya** berurutan: (1) penyimpanan foto, (2) sesi di basis data, (3) jumlah worker PHP, (4) koneksi basis data per instance. Penanganan:

1. **Foto**: pakai disk objek (`NOA_DISK_UNGGAH=s3` dengan `league/flysystem-aws-s3-v3`), perkecil gambar saat unggah, dan beri aturan retensi.
2. **Sesi dan cache** di Redis (bukan `database`): tiap permintaan menulis sesi, di basis data itu menjadi beban tulis tetap.
3. **PHP-FPM**: `pm.max_children` sekitar RAM dibagi 60 MB. Tambah instance, bukan hanya worker.
4. **Koneksi**: pgBouncer (mode transaksi) di depan PostgreSQL bila total worker > 100.
5. **Aset statis** (`/build`, font, gambar) lewat CDN; sudah bernama berhash dan bisa di-cache lama.

### Pertumbuhan data jangka panjang

`recording_harian` adalah tabel terbesar (±35 baris per periode). Pada 100.000 peternak dan 5 tahun ia mencapai sekitar 1,6 miliar baris; sebelum itu partisi per tahun (`PARTITION BY RANGE (tanggal)`) dan arsipkan periode yang sudah ditutup lebih dari 3 tahun. Sampai ±100 juta baris (puluhan ribu peternak) satu tabel dengan indeks yang ada cukup.

## 5. Cadangan dan pemulihan

- **Harian**: `pg_dump -Fc` ke penyimpanan di luar server utama, simpan 14 hari harian dan 12 bulan bulanan. Penyedia terkelola (Neon, Supabase, RDS) menyediakan ini dan pemulihan titik waktu (PITR); aktifkan.
- **Foto/lampiran**: versi objek aktif di bucket, atau salin harian.
- **Uji pemulihan**: sebulan sekali pulihkan cadangan ke basis data kosong, jalankan `php artisan migrate --pretend` dan buka satu periode. Cadangan yang belum pernah dipulihkan belum bisa dianggap ada.
- **Rilis aman**: migrasi bersifat penambahan (kolom/indeks baru, tidak menghapus kolom yang masih dipakai) sehingga rilis lama dan baru bisa hidup berdampingan sebentar; indeks besar dibuat dengan `CREATE INDEX CONCURRENTLY` di luar transaksi.
- **Rollback**: jaga artefak rilis sebelumnya; `php artisan migrate:rollback --step=1` hanya bila migrasi terakhir menyediakan `down()` (semuanya menyediakan).

## 6. Operasional harian

| Pantau | Ambang | Tindakan |
|---|---|---|
| Galat 5xx | > 1% permintaan | Periksa Sentry/log; kembali ke rilis sebelumnya |
| Waktu respons | p95 > 1 detik | Periksa `pg_stat_statements` untuk kueri lambat; tambah worker |
| Antrean | umur pekerjaan > 5 menit | Periksa worker |
| Ruang disk basis data/penyimpanan | > 70% | Tambah ruang, arsipkan data lama |
| Cadangan | gagal 1 kali | Perbaiki hari itu |

## 7. Mengulang pengukuran

```bash
# basis data terpisah, jangan pakai data nyata
docker exec noa-pgsql psql -U noa -d postgres -c "CREATE DATABASE noa_beban OWNER noa;"
export DB_DATABASE=noa_beban SESSION_DRIVER=array CACHE_STORE=array
php artisan migrate --force
NOA_BEBAN_PETERNAK=100 NOA_BEBAN_KANDANG=4 NOA_BEBAN_SIKLUS=6 php artisan db:seed --class=BebanSeeder --force
# peternak besar (40 kandang, 320 periode)
NOA_BEBAN_PETERNAK=1 NOA_BEBAN_MULAI=9001 NOA_BEBAN_KANDANG=40 NOA_BEBAN_SIKLUS=8 php artisan db:seed --class=BebanSeeder --force
```

`BebanSeeder` membuat akun `beban-N@noa.test` (sandi `password`) dengan data massal. Pengukuran waktu dan jumlah query tiap halaman dilakukan dengan memanggil kernel HTTP di dalam proses dan mendengarkan `DB::listen`; hasil di bagian 1 diambil dengan cara itu pada PostgreSQL 17 di laptop pengembangan (jadi angka mutlak waktu akan lebih baik di server, tetapi jumlah query tidak bergantung pada perangkat).
