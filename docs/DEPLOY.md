# Penayangan (deploy)

Ada dua jalur. Untuk tugas kuliah, **pilih satu**, dan **uji sebelum hari presentasi**.

| | Vercel (jalur A) | Render + Docker (jalur B, cadangan) |
|---|---|---|
| Dukungan PHP | Runtime komunitas `vercel-php` (bukan resmi) | Docker biasa, PHP 8.3 + Apache |
| Basis data | **Neon** (PostgreSQL gratis, di luar Vercel) | PostgreSQL gratis bawaan Render |
| Unggah berkas | Tidak tersimpan (disk sementara) -> dinonaktifkan | Juga dinonaktifkan di mode demo |
| Sesi dan cache | Basis data Neon (tabel `sessions` dan `cache` dari migrasi) | Basis data |
| Risiko | Cold start, batas waktu fungsi, runtime komunitas | Layanan gratis "tidur" setelah tidak dipakai (bangun ±30 detik) |

> Kedua jalur memakai **mode demo** (`NOA_DEMO=true`): halaman masuk menampilkan tombol "Coba demo". Data simulasi dibuat otomatis oleh Render saat start pertama; di Vercel dibuat lewat perintah di langkah 4 (atau otomatis saat tombol demo pertama ditekan, ±10 detik).

## Jalur A: Vercel + Neon

> **Penayangan ulang (alamat sudah ada).** Urutan aman: (1) jalankan migrasi dan pemeriksa terhadap Neon dari komputer Anda (langkah 4 dan 5), (2) pastikan tidak ada variabel di dashboard Vercel yang bertentangan dengan `vercel.json` (lihat tabel "Variabel di dashboard"), (3) *Redeploy* (di tab Deployments, pilih deployment terbaru, *Redeploy*, **hapus centang** "Use existing Build Cache"), (4) uji dengan daftar periksa di bagian paling bawah.

1. **Neon**: buat proyek PostgreSQL di <https://neon.tech>, salin *connection string* (`postgresql://...?sslmode=require`).
2. **Vercel**: *Add New -> Project* -> impor repositori GitHub ini. Biarkan *Framework Preset* = *Other*. `vercel.json` sudah mengatur build (`npm ci && npm run build`), fungsi PHP (`api/index.php`), dan variabel dasar.
3. **Environment Variables** (Settings -> Environment Variables), tambahkan:

   | Nama | Nilai |
   |---|---|
   | `APP_KEY` | hasil `php artisan key:generate --show` di komputer Anda |
   | `APP_URL` | alamat proyek Vercel, mis. `https://noa.vercel.app` |
   | `DB_CONNECTION` | `pgsql` |
   | `DB_URL` | connection string Neon |

4. **Migrasi dan data demo** (sekali, dari komputer Anda, mengarah ke basis data Neon). Jalankan lagi setiap kali ada migrasi baru; migrasi hanya menambah, jadi aman dijalankan sebelum deploy dan versi lama tetap berjalan:

   ```bash
   DB_CONNECTION=pgsql DB_URL="postgresql://..." php artisan migrate --force
   DB_CONNECTION=pgsql DB_URL="postgresql://..." php artisan noa:siapkan-demo
   ```

   (Di PowerShell: `$env:DB_URL="..."; $env:DB_CONNECTION="pgsql"; php artisan migrate --force`.)
5. **Periksa konfigurasi** dengan nilai yang sama seperti di Vercel (APP_KEY, APP_URL, `SESSION_DRIVER=database`, `CACHE_STORE=database`):

   ```powershell
   $env:APP_ENV="production"; $env:APP_DEBUG="false"; $env:APP_URL="https://noa-is.vercel.app"
   $env:SESSION_DRIVER="database"; $env:CACHE_STORE="database"; $env:SESSION_SECURE_COOKIE="true"
   $env:DB_CONNECTION="pgsql"; $env:DB_URL="postgresql://..."
   php artisan noa:periksa --produksi
   ```

   Semua baris harus `ok` (peringatan surel dan pendaftaran boleh untuk demo). Perintah ini menangkap sesi cookie, cache array, migrasi tertunda, dan tabel yang belum ada.
6. **Deploy**, lalu buka alamat Vercel dan tekan **Masuk sebagai peternak**.

### Variabel di dashboard

`vercel.json` sudah mengatur `SESSION_DRIVER=database`, `CACHE_STORE=database`, `SESSION_SECURE_COOKIE=true`, `NOA_DEMO=true`, dan `NOA_UNGGAH=false`. **Jangan** menambahkan variabel dengan nama yang sama di dashboard dengan nilai lain (mis. `SESSION_DRIVER=cookie` peninggalan versi lama); nilai di dashboard bisa menimpa. Variabel opsional: `NOA_PENDAFTARAN=false` (tutup pendaftaran publik; disarankan untuk demo portofolio) dan `TRUSTED_PROXIES` (biarkan bawaan `*` di Vercel).

Mengapa sesi dan cache di basis data: sesi cookie dibatasi 4 KB, sedangkan wizard "Buka periode baru" menyimpan tabel standar harian di sesi (±9 KB terenkripsi), sehingga pengguna terlempar keluar di langkah 4. Cache array juga hilang di tiap permintaan serverless, jadi batas laju login dan demo tidak bekerja.

Bila fungsi gagal dimuat (halaman 500 atau tertulis runtime tidak dikenal), periksa *Logs* di dashboard Vercel, lalu pakai **Jalur B**.

## Jalur B: Render (Docker)

1. Dorong repositori ke GitHub.
2. <https://render.com> -> *New -> Blueprint* -> pilih repositori. `render.yaml` membuat layanan web (Docker) dan basis data PostgreSQL.
3. Setelah *build* selesai, buka alamat layanan. `docker/entrypoint.sh` otomatis menjalankan migrasi dan membuat data demo pada start pertama.
4. Isi `APP_URL` di *Environment* dengan alamat layanan (opsional, untuk tautan absolut).

## Variabel penting

| Variabel | Fungsi |
|---|---|
| `NOA_DEMO=true` | Tombol "Coba demo", banner mode demo, tombol "Kembalikan data demo" |
| `NOA_UNGGAH=false` | Sembunyikan unggah foto BTPA dan lampiran RHPP (penyimpanan tidak permanen) |
| `SESSION_DRIVER=database`, `CACHE_STORE=database` | Sesi dan cache di Neon (cookie dibatasi 4 KB dan merusak wizard) |
| `NOA_PENDAFTARAN=false` | Tutup pendaftaran publik |
| `APP_ENV=production`, `APP_DEBUG=false` | Mode produksi: HTTPS dipaksa, galat tidak membocorkan detail |

## Catatan keamanan

Mode demo membuka dua akun contoh tanpa kata sandi **hanya untuk data contoh**. Jangan aktifkan `NOA_DEMO=true` pada penayangan yang berisi data sungguhan.

## Daftar periksa sebelum presentasi

- [ ] `php artisan noa:periksa --produksi` terhadap Neon: tidak ada baris GAGAL
- [ ] Buka alamat publik dari ponsel dan laptop lain
- [ ] Respons halaman masuk memuat `Content-Security-Policy`, `X-Frame-Options: DENY`, dan `Strict-Transport-Security`
- [ ] Wizard **Buka periode baru** sampai langkah 4 (unggah tabel standar) tidak melempar keluar
- [ ] Salah memasukkan kata sandi 6 kali di halaman masuk menghasilkan pesan "terlalu banyak percobaan" (batas laju bekerja)
- [ ] Tombol **Masuk sebagai peternak** dan **ABK** berfungsi
- [ ] Dashboard memuat "Perlu perhatian" dan periode aktif
- [ ] **Kembalikan data demo** berhasil (butuh ±10 detik)
- [ ] Cadangkan tangkapan layar dan rekaman layar demo bila koneksi di ruang presentasi buruk
