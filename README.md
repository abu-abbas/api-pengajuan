# API pengajuan peminjaman ruang rapat

Aplikasi ini mencatat pengajuan melalui REST API. Pengguna mengelola pengajuan sendiri. Admin dapat mengakses semua pengajuan dan memberi keputusan.

- [Instalasi lokal](#instalasi-lokal)
- [Akun dan ruangan demo](#akun-dan-ruangan-demo)
- [Arsitektur](#arsitektur)
- [Kontrak API](#kontrak-api)
- [Postman](#postman)
- [Contoh curl](#contoh-curl)
- [Pengujian](#pengujian)
- [Keamanan](#keamanan)
- [Analisis tugas 3 dan 4](jawaban_analisis.md)

## Instalasi lokal

Gunakan PHP 8.4.1 atau versi 8.x yang lebih baru dan Composer 2. Laravel 13 mendukung PHP 8.3. Versi Symfony dalam `composer.lock` memerlukan PHP 8.4.1 atau lebih baru. Aktifkan PDO SQLite, mbstring, XML, DOM, cURL dan ekstensi PHP standar.

Jalankan perintah berikut dari direktori proyek pada instalasi baru. Jika memakai mesin Cloud ini, jalankan `source /workspace/php-env` terlebih dahulu untuk mengaktifkan PHP dan Composer lokal.

```bash
composer install
composer check-platform-reqs
test -f .env || cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=9000 --no-reload
```

Buat kunci hanya saat instalasi pertama. Simpan kunci yang sudah ada. Untuk menjalankan ulang aplikasi, cukup jalankan perintah terakhir. Jalankan `curl -i http://127.0.0.1:9000/up` dari terminal lain. Server yang aktif merespons dengan HTTP 200.

## Akun dan ruangan demo

`DatabaseSeeder` memanggil `UserSeeder` dan menambahkan ruangan. Jalankan `php artisan db:seed --class=UserSeeder` jika hanya memerlukan akun. Seeder mencari email yang sudah ada dan mempertahankan kata sandinya.

| Peran | Email | Kata sandi awal |
|---|---|---|
| Admin | admin@instansi.go.id | password |
| Pengguna | budi@instansi.go.id | password |
| Pengguna | siti@instansi.go.id | password |

Basis data baru berisi Ruang A (ID 1, kapasitas 12) dan Ruang B (ID 2, kapasitas 24). Seeder demo hanya berjalan di lingkungan `local` dan `testing`. Gunakan basis data terpisah untuk produksi.

## Arsitektur

| Komponen | Tanggung jawab |
|---|---|
| [Routes](routes/api.php) dan [ApiContext](app/Http/Middleware/ApiContext.php) | Menentukan endpoint, autentikasi, batas permintaan dan ID permintaan. |
| [FormRequest](app/Http/Requests) | Memeriksa parameter dan isi permintaan. |
| [PengajuanPolicy](app/Policies/PengajuanPolicy.php) | Memeriksa hak akses untuk detail, perubahan dan penghapusan. |
| [Controller](app/Http/Controllers) | Meneruskan input yang valid ke service dan mengembalikan respons HTTP. |
| [Service](app/Services) | Mengelola token, kepemilikan, perubahan status, transaksi dan pencarian. |
| [Pengajuan](app/Models/Pengajuan.php) | Membatasi hasil pencarian sesuai pengguna dan menerapkan soft delete. |
| [PengajuanResource](app/Http/Resources/PengajuanResource.php) | Menentukan kolom yang boleh tampil. |
| [ApiErrors](app/Exceptions/ApiErrors.php) | Menghasilkan respons kesalahan JSON dan log terstruktur. |

Proyek memakai tabel `pengajuans` sesuai Tugas 1. Foreign key menghubungkan setiap pengajuan dengan `users` dan `ruangans`. Saat perubahan berlangsung, transaksi SQLite `IMMEDIATE` mengambil kunci tulis sebelum service membaca ulang status.

## Kontrak API

Gunakan JSON untuk login, pembuatan dan perubahan data. Kirim header `Authorization: Bearer <token>` untuk semua endpoint kecuali login.

| Metode | Endpoint | Hasil sukses |
|---|---|---|
| POST | `/api/login` | 200, `token_type` dan `token` |
| POST | `/api/logout` | 204, token aktif dicabut |
| GET | `/api/pengajuan` | 200, `data`, `links` dan `meta` |
| POST | `/api/pengajuan` | 201, pengajuan baru dalam `data` |
| GET | `/api/pengajuan/{id}` | 200, detail dalam `data` |
| PUT | `/api/pengajuan/{id}` | 200, data lengkap setelah perubahan |
| DELETE | `/api/pengajuan/{id}` | 204, sistem mengisi `deleted_at` |

Login memerlukan `email` dan `password`. Untuk POST dan PUT pengajuan, kirim semua kolom wajib berikut.

| Kolom | Aturan |
|---|---|
| `ruangan_id` | Bilangan bulat positif. Ruangan harus tersedia di tabel `ruangans`. |
| `judul_kegiatan` | Teks wajib, maksimal 255 karakter. |
| `tanggal` | Format YYYY-MM-DD. Gunakan hari ini atau tanggal setelahnya berdasarkan zona Asia/Jakarta. |
| `jam_mulai`, `jam_selesai` | Format HH:mm. Jam selesai harus setelah jam mulai pada hari yang sama. |
| `status` (opsional) | Nilai awal `draft`. PUT mempertahankan status saat kolom ini tidak dikirim. |

### Aturan status

1. Buat pengajuan dengan status `draft` atau `diajukan`.
2. Pemilik atau admin dapat mengubah data dan berpindah antara kedua status tersebut.
3. Hanya admin dapat mengubah `diajukan` menjadi `disetujui` atau `ditolak`. Kirim data lengkap melalui PUT.
4. Status keputusan bersifat final. Sistem menolak PUT berikutnya dengan HTTP 422. Pemilik atau admin masih dapat melakukan soft delete.

Sistem mencatat pengajuan. Pemeriksaan bentrok jadwal antarpermintaan belum termasuk dalam cakupan ini.

### Pencarian

| Parameter | Nilai yang diizinkan | Nilai awal |
|---|---|---|
| `status` | Salah satu dari empat status | Semua status |
| `sort` | `created_at`, `tanggal`, `jam_mulai`, `status` | `created_at` |
| `order` | `asc`, `desc` | `desc` |
| `page` | 1–100000 | 1 |
| `per_page` | 1–100 | 10 |

## Postman

1. Jalankan API sesuai [Instalasi lokal](#instalasi-lokal) di komputer yang menjalankan Postman Desktop. Jika memakai server lain, pastikan Postman dapat menjangkaunya.
2. Klik **Import**. Pilih [collection](postman/Pengajuan.postman_collection.json) dan [environment](postman/Lokal.postman_environment.json).
3. Pilih environment **Pengajuan - Lokal**. Nilai awal `base_url` adalah `http://127.0.0.1:9000/api`. Sesuaikan alamat jika perlu. Pertahankan akhiran `/api` tanpa garis miring tambahan.
4. Buka collection **API Pengajuan Ruang Rapat**. Pilih **Run collection** dan jalankan satu iterasi sesuai urutan folder.

Runner menyimpan token Budi, Siti dan admin secara terpisah. Saat membuat draft, skrip memilih tanggal besok di Jakarta dan menyimpan ID pengajuan baru. Pada akhir pengujian, runner melakukan soft delete pada pengajuan uji dan mencabut ketiga token.

Hasil yang diharapkan adalah 18 permintaan dan 32 pemeriksaan lulus. Respons 401, 403, 422 dan 404 pada skenario penolakan adalah bagian dari pengujian. Jika menerima 429, tunggu sesuai header `Retry-After`. Satu iterasi mengirim satu permintaan login untuk setiap akun demo.

Untuk mencoba secara manual, kirim **Login budi** lalu **Budi • Buat draft**. Lanjutkan dengan **Budi • Lihat detail** dan **Budi • Kirim pengajuan**. Jalankan **Logout budi** setelah selesai. Simpan token hanya di lingkungan lokal.

## Contoh curl

Jalankan contoh ini secara berurutan di Bash. Gunakan akun lokal Budi. Contoh memakai PHP untuk membaca JSON dan menentukan tanggal besok.

```bash
BASE=http://127.0.0.1:9000/api
TOKEN=$(curl -fsS "$BASE/login" -H 'Content-Type: application/json' \
  -d '{"email":"budi@instansi.go.id","password":"password"}' |
  php -r 'echo json_decode(stream_get_contents(STDIN))->token;')

api() {
  curl -sS -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' "$@"
}

TANGGAL=$(php -r 'date_default_timezone_set("Asia/Jakarta"); echo date("Y-m-d", strtotime("tomorrow"));')
DATA=$(printf '{"ruangan_id":1,"judul_kegiatan":"Rapat evaluasi","tanggal":"%s","jam_mulai":"09:00","jam_selesai":"10:00","status":"diajukan"}' "$TANGGAL")
HASIL=$(api -d "$DATA" "$BASE/pengajuan")
printf '%s\n' "$HASIL"
ID=$(printf '%s' "$HASIL" | php -r 'echo json_decode(stream_get_contents(STDIN))->data->id;')

api "$BASE/pengajuan?status=diajukan&sort=created_at&order=desc"
api "$BASE/pengajuan/$ID"
api -X PUT -d "${DATA/evaluasi/koordinasi}" "$BASE/pengajuan/$ID"
api -i -X DELETE "$BASE/pengajuan/$ID"
api -i -X POST "$BASE/logout"
unset TOKEN
```

## Batas login dan proxy

Setiap permintaan ke `POST /api/login` memakai kuota berikut. Sistem menghitung login berhasil dan gagal. Jika salah satu batas tercapai, permintaan berikutnya menerima HTTP 429 dan header `Retry-After`.

| Cakupan | Batas per menit |
|---|---:|
| Satu pasangan email dan IP | 5 |
| Satu email dari semua IP | 10 |
| Semua permintaan dari satu IP | 60 secara default, diatur melalui `LOGIN_PER_IP` |

Budi dan Siti dapat memakai IP publik yang sama. Saat Budi mencapai batas lima percobaan, Siti masih dapat login selama kuota emailnya dan kuota gabungan IP tersedia. NAT atau forward proxy kantor dapat menyembunyikan IP masing-masing perangkat. Sesuaikan `LOGIN_PER_IP` dengan jumlah pengguna dan kapasitas server.

Biarkan `TRUSTED_PROXIES` kosong untuk koneksi langsung. Jika ada reverse proxy yang dikelola sendiri, masukkan alamat IP proxy yang terhubung ke aplikasi. Untuk beberapa proxy berantai, cantumkan semua alamat proxy tepercaya yang dilalui. Contoh konfigurasi di `.env` menggunakan dua proxy.

```dotenv
TRUSTED_PROXIES=192.0.2.10,192.0.2.11
LOGIN_PER_IP=60
```

Ganti IP contoh dengan alamat IPv4 atau IPv6 individual. Pastikan proxy terluar menimpa `X-Forwarded-For` dengan IP koneksi klien. Proxy berikutnya menambahkan IP pengirim ke rantai tersebut. Laravel hanya memakai header ini jika koneksi langsung berasal dari proxy tepercaya. Alamat NAT pengguna tidak perlu didaftarkan. Setelah mengubah konfigurasi, jalankan `php artisan config:clear` di lokal atau bangun ulang cache dengan `php artisan config:cache` di produksi.

## Penelusuran log

Salin nilai header respons `X-Request-ID` dari Postman. Cari nilai tersebut di `storage/logs/laravel.log`. Middleware `ApiContext` membuat UUID di server sebelum meneruskan permintaan `/api/*`. Semua log Laravel selama pemrosesan permintaan memakai `context.request_id` yang sama di seluruh channel. Respons error juga memuat `request_id` di body JSON.

Middleware membersihkan ID saat permintaan berakhir. Log di luar siklus permintaan, seperti perintah Artisan terpisah, tidak mewarisi ID tersebut.

## Pengujian

PHPUnit menggunakan SQLite dalam memori. Unit test memeriksa aturan perubahan status. Feature test memeriksa request HTTP, database, hak akses, validasi, log, token dan seeder.

Tes regresi N+1 membandingkan halaman berisi 1 dan 100 pengajuan untuk pemilik dan admin. Kedua ukuran halaman memakai dua query untuk pagination, satu untuk menghitung total dan satu untuk mengambil data. Tes memakai autentikasi simulasi Sanctum dan cache dalam memori. Eloquent memblokir lazy loading pada koleksi model di lingkungan lokal dan pengujian. UserSeeder memasukkan tiga akun dalam satu query.

```bash
php artisan test --testsuite=Unit
php artisan test --testsuite=Feature
vendor/bin/pint --test
composer validate --strict
composer audit --locked
```

Tangkapan layar berikut merangkum hasil curl dari instalasi terpisah. Budi membuat pengajuan, Siti menerima HTTP 403, lalu admin menyetujui dan menghapus pengajuan. Setelah logout, token Budi menghasilkan HTTP 401.

![Transkrip pengujian curl](docs/hasil-curl.png)

## Keamanan

Kontrol aplikasi mengacu pada [OWASP API Security Top 10 2023](https://owasp.org/API-Security/editions/2023/en/0x11-t10/).

| Risiko | Kontrol |
|---|---|
| API1 dan API5, akses objek dan fungsi | Policy memeriksa pemilik. Scope membatasi daftar. Service memeriksa peran sebelum keputusan. |
| API2, autentikasi | Laravel menyimpan hash kata sandi. Sanctum membatasi umur token hingga 120 menit. Logout mencabut token yang dipakai. |
| API3, akses properti | Server menentukan pemilik. Input `user_id` dan `is_admin` ditolak. Resource membatasi kolom keluaran. |
| API4 dan API6, penggunaan sumber daya | Login memakai [batas berlapis](#batas-login-dan-proxy). Endpoint terproteksi dibatasi 60 kali per menit per pengguna. |
| API8, konfigurasi | Debug nonaktif, CORS lintas origin dinonaktifkan, respons API memakai `no-store` dan `nosniff`. |
| API9, inventaris | Periksa endpoint dengan `php artisan route:list --path=api`. |

Sebelum produksi, gunakan HTTPS, arahkan document root ke `public/`, tetapkan `APP_ENV=production` dan `APP_DEBUG=false`. Simpan kunci serta basis data di luar akses publik. Batasi ukuran request di reverse proxy. Lindungi log dan terapkan rotasi. Jalankan audit dependensi serta peninjauan kontrol di lingkungan tujuan. Pengujian lokal belum mencakup audit OWASP menyeluruh.
