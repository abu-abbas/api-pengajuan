# API pengajuan peminjaman ruang rapat

REST API ini menggunakan Laravel 13, Sanctum dan SQLite. Pengguna mengelola pengajuan sendiri. Admin dapat mengakses semua pengajuan dan memberi keputusan.

- [Instalasi lokal](#instalasi-lokal)
- [Data demo lintas tahun](#data-demo-lintas-tahun)
- [Uji pagination dan N+1](#uji-pagination-dan-n1)
- [Arsitektur](#arsitektur)
  - [Diagram pola arsitektur](#diagram-pola-arsitektur)
  - [Struktur direktori](#struktur-direktori)
- [Kontrak API](#kontrak-api)
- [Postman](#postman)
- [Contoh curl](#contoh-curl)
- [Batas login dan proxy](#batas-login-dan-proxy)
- [Penelusuran log](#penelusuran-log)
- [Pengujian](#pengujian)
- [Keamanan](#keamanan)
- [Analisis tugas 3 dan 4](jawaban_analisis.md)

## Instalasi lokal

Gunakan Composer 2 dan PHP 8.4.1 atau versi 8.x yang lebih baru sesuai `composer.json` dan `composer.lock`. Aktifkan PDO SQLite, mbstring, XML, DOM, cURL dan ekstensi PHP standar.

Jalankan perintah berikut di Bash dari direktori proyek pada instalasi baru. Jika mesin Cloud menyediakan berkas `/workspace/php-env`, jalankan `source /workspace/php-env` terlebih dahulu.

```bash
composer install
composer check-platform-reqs
if [ ! -f .env ]; then
  cp .env.example .env
  php artisan key:generate
fi
touch database/database.sqlite
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=9000 --no-reload
```

Jika berkas `.env` sudah ada dan `APP_KEY` masih kosong, jalankan `php artisan key:generate` sekali. Pertahankan kunci yang sudah terisi. Untuk menjalankan ulang aplikasi, cukup jalankan perintah terakhir. Jalankan `curl -i http://127.0.0.1:9000/up` dari terminal lain. Server yang aktif merespons dengan HTTP 200.

## Data demo lintas tahun

Untuk memperbarui database lokal yang sudah ada, jalankan `php artisan migrate --seed`. Perintah ini menambahkan indeks dan mengisi data demo. Gunakan lingkungan `local` atau `testing`.

[DatabaseSeeder](database/seeders/DatabaseSeeder.php) menjalankan tiga seeder dalam satu transaksi. Pada database baru, hasilnya adalah **3 pengguna, 10 ruangan dan 3.600 pengajuan**.

| Peran | Email | Kata sandi awal |
|---|---|---|
| Admin | admin@instansi.go.id | password |
| Pengguna | budi@instansi.go.id | password |
| Pengguna | siti@instansi.go.id | password |

- [UserSeeder](database/seeders/UserSeeder.php) memasukkan tiga akun dalam satu query. Email yang sudah terdaftar mempertahankan kata sandi dan perannya.
- [RuanganSeeder](database/seeders/RuanganSeeder.php) menyiapkan Ruang A sampai J dengan kapasitas 8–80 orang. Setiap ruangan mendapat 360 pengajuan.
- [PengajuanSeeder](database/seeders/PengajuanSeeder.php) membuat 100 pengajuan per bulan selama 36 bulan. Tanggal kegiatan dimulai pada 1 Januari tahun sebelumnya dan berakhir pada 31 Desember tahun berikutnya. Tahun acuan mengikuti waktu Jakarta saat pengisian pertama.

| Pemilik | Draft | Diajukan | Disetujui | Ditolak | Total |
|---|---:|---:|---:|---:|---:|
| Budi | 450 | 450 | 450 | 450 | 1.800 |
| Siti | 450 | 450 | 450 | 450 | 1.800 |
| Total | 900 | 900 | 900 | 900 | 3.600 |

Jika pengisian pertama berlangsung pada 2026, data mencakup 2025–2027. Setiap tahun berisi 1.200 pengajuan. Data historis membantu menguji pencarian. Validasi POST dan PUT tetap mengharuskan tanggal hari ini atau sesudahnya.

Seeder melewati seluruh paket pengajuan jika menemukan judul berawalan `[Demo Rapat] `, termasuk pada baris yang sudah dihapus secara logis. Menjalankan ulang seeder mempertahankan rentang tahun, perubahan dan penghapusan selama penanda tersebut masih ada. Data di luar paket demo dapat menambah jumlah hasil.

### Uji pagination dan N+1

Untuk melihat pergantian tahun di Postman, jalankan **Login admin**. Gunakan token `{{token_admin}}` sebagai Bearer Token. Pada data demo awal, bandingkan baris terakhir halaman 12 dan baris pertama halaman 13.

```http
GET {{base_url}}/pengajuan?sort=tanggal&order=asc&per_page=100&page=12
GET {{base_url}}/pengajuan?sort=tanggal&order=asc&per_page=100&page=13
```

Tanggal harus berpindah dari 31 Desember ke 1 Januari. Ulangi dengan halaman 24 dan 25 untuk pergantian tahun kedua. Gunakan kolom `tanggal` agar hasil mengikuti jadwal kegiatan.

Untuk mengukur jumlah query dan memeriksa indeks SQLite, jalankan perintah berikut dari direktori proyek.

```bash
php artisan test --filter=DemoPengajuanTest
```

Tes membuat 3.600 pengajuan pada SQLite dalam memori. Tes mengukur query HTTP untuk halaman berisi 1 dan 100 baris, dengan dan tanpa filter status. Lihat [hasil EXPLAIN QUERY PLAN](jawaban_analisis.md#rencana-query-sqlite) untuk urutan bawaan `created_at DESC, id DESC`.

## Arsitektur

### Diagram pola arsitektur

Aplikasi memakai **arsitektur berlapis (Layered Architecture)** dengan **Slim Controller** dan **Service Layer**. Laravel menyuntikkan service melalui konstruktor controller. Controller menangani HTTP, service menjalankan aturan bisnis, dan model Eloquent mengakses SQLite.

Diagram menunjukkan jalur pemanggilan utama. Garis putus-putus menandai pemeriksaan akses, penyusunan respons dan penanganan kesalahan.

```mermaid
flowchart TD
    client["Klien API"] --> context["ApiContext · ID permintaan"]
    context --> routes["routes/api.php"]
    routes -->|Login| login["Kuota login dan LoginRequest"]
    routes -->|Rute terproteksi| auth["Sanctum dan kuota pengguna"]
    login --> ac["AuthController"]
    auth -->|Logout| ac
    auth -->|Pengajuan| input["Binding model dan validasi sesuai rute"]
    input --> pc["PengajuanController"]
    input -.->|PUT| policy["PengajuanPolicy"]
    pc -.->|Detail dan hapus| policy
    pc -.->|Daftar, detail, buat, ubah| resource["PengajuanResource"]
    ac --> tokens["AuthService"]
    pc -->|Daftar, buat, ubah, hapus| service["PengajuanService"]
    tokens --> users["User dan token Sanctum"]
    service --> model["Pengajuan"]
    users --> db[("SQLite")]
    model --> db
    context -.->|Exception selama permintaan| errors["Handler global · ApiErrors"]
    errors -.-> failure["JSON kesalahan dan log"]
```

- **Daftar** — `IndexPengajuanRequest` memvalidasi filter. Service menerapkan `visibleTo` sebelum pagination. Resource menyusun koleksi JSON.
- **Detail** — Laravel mengambil model melalui route model binding. Controller memeriksa izin `view` dan mengirim model langsung ke resource.
- **Perubahan** — `PengajuanRequest` memeriksa izin `update` sebelum validasi. Service membaca ulang status di dalam transaksi dan memeriksa aturan `PengajuanStatus`.
- **Penghapusan** — Controller memeriksa izin `delete`. Service menjalankan soft delete. Controller mengembalikan HTTP 204.

### Tanggung jawab komponen

| Komponen | Tanggung jawab |
|---|---|
| [Routes](routes/api.php) | Menentukan endpoint, autentikasi Sanctum dan pembatasan permintaan. |
| [ApiContext](app/Http/Middleware/ApiContext.php) | Membuat ID permintaan, membagikannya ke logger dan memasangnya pada header respons. |
| [AppServiceProvider](app/Providers/AppServiceProvider.php) | Menetapkan kuota login dan mencegah lazy loading di lingkungan lokal dan pengujian. |
| [FormRequest](app/Http/Requests) | Memeriksa parameter dan isi permintaan. |
| [PengajuanPolicy](app/Policies/PengajuanPolicy.php) | Memeriksa hak akses untuk detail, perubahan dan penghapusan. |
| [Controller](app/Http/Controllers) | Meneruskan input yang valid ke service dan mengembalikan respons HTTP. |
| [Service](app/Services) | Mengelola token, kepemilikan, perubahan status, transaksi dan pencarian. |
| [Pengajuan](app/Models/Pengajuan.php) | Membatasi hasil pencarian sesuai pengguna dan menerapkan soft delete. |
| [PengajuanResource](app/Http/Resources/PengajuanResource.php) | Menentukan kolom yang boleh tampil. |
| [ApiErrors](app/Exceptions/ApiErrors.php) | Menghasilkan respons kesalahan JSON dan log terstruktur. |

Proyek memakai tabel `pengajuans` sesuai Tugas 1. Foreign key menghubungkan setiap pengajuan dengan `users` dan `ruangans`. Saat perubahan berlangsung, transaksi SQLite `IMMEDIATE` mengambil kunci tulis sebelum service membaca ulang status.

### Struktur direktori

Pohon berikut menampilkan berkas utama yang digunakan untuk menjalankan, memeriksa dan menguji API.

```text
api-pengajuan/
├── app/
│   ├── Enums/
│   │   └── PengajuanStatus.php
│   ├── Exceptions/
│   │   └── ApiErrors.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── AuthController.php
│   │   │   ├── Controller.php
│   │   │   └── PengajuanController.php
│   │   ├── Middleware/
│   │   │   └── ApiContext.php
│   │   ├── Requests/
│   │   │   ├── IndexPengajuanRequest.php
│   │   │   ├── LoginRequest.php
│   │   │   └── PengajuanRequest.php
│   │   └── Resources/
│   │       └── PengajuanResource.php
│   ├── Models/
│   │   ├── Pengajuan.php
│   │   └── User.php
│   ├── Policies/
│   │   └── PengajuanPolicy.php
│   ├── Providers/
│   │   └── AppServiceProvider.php
│   └── Services/
│       ├── AuthService.php
│       └── PengajuanService.php
├── bootstrap/
│   ├── app.php
│   └── providers.php
├── config/
│   ├── auth.php
│   ├── database.php
│   ├── logging.php
│   ├── sanctum.php
│   └── trustedproxy.php
├── database/
│   ├── factories/
│   │   └── UserFactory.php
│   ├── migrations/
│   └── seeders/
│       ├── DatabaseSeeder.php
│       ├── PengajuanSeeder.php
│       ├── RuanganSeeder.php
│       └── UserSeeder.php
├── docs/
│   └── hasil-curl.png
├── postman/
│   ├── Lokal.postman_environment.json
│   └── Pengajuan.postman_collection.json
├── public/
│   └── index.php
├── routes/
│   └── api.php
├── storage/
│   └── logs/
├── tests/
│   ├── Feature/
│   │   ├── AuthTest.php
│   │   ├── DemoPengajuanTest.php
│   │   └── PengajuanTest.php
│   ├── Unit/
│   │   └── PengajuanStatusTest.php
│   └── TestCase.php
├── .env.example
├── artisan
├── composer.json
├── composer.lock
├── jawaban_analisis.md
├── phpunit.xml
└── README.md
```

Saat instalasi, Composer mengisi `vendor/`. Konfigurasi lokal berada di `.env`. Secara default, aplikasi memakai `database/database.sqlite` dan menulis log ke `storage/logs/laravel.log`. Git mengabaikan berkas lokal tersebut.

## Kontrak API

Gunakan `Content-Type: application/json` untuk login, pembuatan dan perubahan data. Kirim header `Authorization: Bearer <token>` untuk semua endpoint API kecuali login. Token berlaku 120 menit. Logout mencabut token yang digunakan untuk permintaan tersebut.

Setiap respons `/api/*` yang diproses middleware membawa `X-Request-ID`. Lihat [format kesalahan dan tindakan klien](jawaban_analisis.md#respons-kesalahan) untuk menangani respons 4xx atau 5xx.

| Metode | Endpoint | Hasil sukses |
|---|---|---|
| POST | `/api/login` | 200, `token_type` dan `token` |
| POST | `/api/logout` | 204, token aktif dicabut |
| GET | `/api/pengajuan` | 200, `data`, `links` dan `meta` |
| POST | `/api/pengajuan` | 201, pengajuan baru dalam `data` |
| GET | `/api/pengajuan/{id}` | 200, detail dalam `data` |
| PUT | `/api/pengajuan/{id}` | 200, data lengkap setelah perubahan |
| DELETE | `/api/pengajuan/{id}` | 204, sistem mengisi `deleted_at` |

Login memerlukan `email` dan `password`. Untuk POST dan PUT pengajuan, kirim lima kolom wajib dan pilih `status` jika perlu. Server menentukan pemilik dari pengguna yang login. Jika body memuat `user_id` atau `is_admin`, API merespons dengan HTTP 422.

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

Satu iterasi menjalankan 18 permintaan dengan 32 pemeriksaan. Respons 401, 403, 422 dan 404 pada skenario penolakan adalah bagian dari pengujian. Jika menerima 429, tunggu sesuai header `Retry-After`. Satu iterasi mengirim satu permintaan login untuk setiap akun demo.

| Variabel environment | Penggunaan |
|---|---|
| `base_url`, `ruangan_id` | Alamat API dan ID ruangan. Gunakan ID ruangan yang sudah ada. |
| `email_*`, `password_*` | Kredensial pengguna demo. Sesuaikan jika kata sandi lokal sudah berubah. |
| `token_budi`, `token_siti`, `token_admin` | Skrip mengisi token setelah login dan membersihkannya setelah logout berhasil. |
| `tanggal`, `pengajuan_id` | Skrip mengisi tanggal saat membuat draft dan mengambil ID dari respons HTTP 201. |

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

Server memeriksa kuota IP untuk setiap permintaan ke `POST /api/login`. Jika body memuat email berupa teks yang terisi, dua batas tambahan berlaku. Sistem menghitung login yang berhasil dan gagal, termasuk permintaan yang gagal validasi. Saat kuota habis, API mengembalikan HTTP 429. Tunggu sesuai jumlah detik pada header `Retry-After`.

| Cakupan | Batas per menit |
|---|---:|
| Satu pasangan email dan IP | 5 |
| Satu email dari semua IP | 10 |
| Semua permintaan dari satu IP | 60 secara default, diatur melalui `LOGIN_PER_IP` |

Setelah login, semua endpoint terproteksi berbagi batas 60 permintaan per menit per ID pengguna, termasuk logout. Beberapa token dari satu akun memakai kuota yang sama.

### Jaringan kantor dengan NAT

Budi dan Siti dapat memakai IP publik yang sama. Saat Budi mencapai batas lima percobaan, Siti masih dapat login selama kuota emailnya dan kuota gabungan IP tersedia. NAT atau forward proxy kantor dapat menyembunyikan IP masing-masing perangkat. Sesuaikan `LOGIN_PER_IP` dengan jumlah pengguna dan kapasitas server.

### Reverse proxy

Biarkan `TRUSTED_PROXIES` kosong untuk koneksi langsung. Jika ada reverse proxy yang dikelola sendiri, masukkan alamat IP proxy yang terhubung ke aplikasi. Untuk beberapa proxy berantai, cantumkan semua alamat proxy tepercaya yang dilalui. Contoh konfigurasi di `.env` menggunakan dua proxy.

```dotenv
TRUSTED_PROXIES=192.0.2.10,192.0.2.11
LOGIN_PER_IP=60
```

1. Ganti IP contoh dengan alamat IPv4 atau IPv6 individual. [Konfigurasi proxy](config/trustedproxy.php) mengabaikan wildcard, CIDR dan nama host.
2. Atur proxy terluar agar menimpa `X-Forwarded-For` dengan IP koneksi klien. Proxy berikutnya menambahkan IP pengirim ke rantai tersebut.
3. Daftarkan hanya proxy yang dikelola dan dipercaya. [Konfigurasi middleware](bootstrap/app.php) membatasi header tepercaya pada `X-Forwarded-For`. Laravel mengabaikan header itu jika pengirim langsung berada di luar daftar.
4. Jalankan `php artisan config:clear` di lokal atau `php artisan config:cache` di produksi. Jalankan ulang proses server yang memuat konfigurasi lama.

Untuk memeriksa kedua skenario, jalankan `php artisan test --filter=AuthTest`. Tes menggunakan IP simulasi. Konfigurasi proxy aktual tetap perlu diperiksa pada jaringan tujuan.

## Penelusuran log

Salin nilai header respons `X-Request-ID` dari Postman. Cari nilai tersebut di `storage/logs/laravel.log`. Middleware `ApiContext` membuat UUID di server sebelum meneruskan permintaan `/api/*`. Semua log Laravel selama pemrosesan permintaan memakai `context.request_id` yang sama di seluruh channel. Respons error juga memuat `request_id` di body JSON.

Untuk mencoba, kirim `GET /api/pengajuan` tanpa token dari terminal server lokal. Contoh berikut mengambil ID dari respons 401 dan mencari entri log terkait.

```bash
REQUEST_ID=$(curl -sS -D - -o /dev/null http://127.0.0.1:9000/api/pengajuan |
  awk 'tolower($1) == "x-request-id:" {sub(/\r$/, "", $2); print $2}')
test -n "$REQUEST_ID" && grep -F "$REQUEST_ID" storage/logs/laravel.log
```

`ApiErrors` menulis kejadian `api.error` untuk kesalahan. Permintaan yang berhasil dapat memiliki header ID tanpa entri log jika aplikasi tidak menulis pesan. Middleware membersihkan ID saat permintaan berakhir. Perintah Artisan terpisah tidak mewarisi ID tersebut.

## Pengujian

Hasil verifikasi lokal menggunakan Laravel 13.48.0 dan SQLite. PHPUnit memakai basis data dalam memori. Newman dan curl memakai server uji dengan basis data terpisah.

| Pemeriksaan | Hasil | Cakupan |
|---|---|---|
| [Unit](tests/Unit) | 9 tes, 9 assertion lulus | Perubahan status dan keputusan admin |
| [Feature](tests/Feature) | 27 tes, 249 assertion lulus | CRUD, token, hak akses, validasi, proxy, kuota, ID log, indeks, query dan data lintas tahun |
| Postman melalui Newman | 18 permintaan, 32 pemeriksaan lulus | Alur tiga pengguna dan respons penolakan |
| curl | 21 permintaan sesuai harapan | Hak akses, keputusan, logout, IP bersama dan kecocokan ID log |

Untuk memeriksa kemampuan tes mendeteksi regresi, delapan jenis kesalahan disimulasikan satu per satu pada salinan kode terpisah. Setiap simulasi membuat tes terkait gagal.

| Kesalahan yang disimulasikan | Dampak yang terdeteksi |
|---|---|
| Pencarian pengguna per baris | Jumlah query naik dari 2 menjadi 102 untuk 100 pengajuan. |
| Indeks urutan bawaan admin dihilangkan | SQLite kembali membuat B-tree sementara untuk mengurutkan hasil. |
| Seeder hanya mengisi 35 bulan | Pemeriksaan distribusi mendeteksi satu bulan yang hilang. |
| ID log berbeda dari ID respons | Pemeriksaan ID pada log gagal. |
| Kuota lima percobaan hanya memakai IP | Akun yang berbagi IP menerima 429 terlalu awal. |
| Batas per email dinaikkan dari 10 ke 11 | Permintaan ke-11 mencapai validasi dan menghasilkan 422, padahal tes mengharapkan 429. |
| Filter kepemilikan dihapus | Pengguna melihat pengajuan milik orang lain. |
| Aplikasi mengabaikan IP yang diteruskan proxy tepercaya | Dua klien berbeda memakai kuota IP yang sama. |

Jalankan perintah berikut dari direktori proyek.

```bash
php artisan test --testsuite=Unit
php artisan test --testsuite=Feature
vendor/bin/pint --test
composer validate --strict
```

Jika Newman 6 tersedia, jalankan collection pada server demo yang aktif.

```bash
newman run postman/Pengajuan.postman_collection.json -e postman/Lokal.postman_environment.json
```

Tes [pencegahan N+1](jawaban_analisis.md#pencegahan-n1) memeriksa dua query pagination untuk 1 dan 100 baris. Autentikasi dan cache database dapat menambah query pada permintaan HTTP nyata.

### Bukti pengujian curl

Budi berhasil login satu kali, lalu gagal empat kali dalam satu menit. Pada percobaan keenam, server mengembalikan 429. Siti tetap dapat login dari IP yang sama. Tangkapan layar menunjukkan kecocokan ID di header, body dan log.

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

Sebelum produksi, gunakan HTTPS, arahkan document root ke `public/`, tetapkan `APP_ENV=production` dan `APP_DEBUG=false`. Simpan kunci serta basis data di luar akses publik. Batasi ukuran request di reverse proxy. Lindungi log dan terapkan rotasi. Jalankan `composer audit --locked` dengan akses ke layanan advisori Packagist. Tinjau kontrol keamanan di lingkungan tujuan. Pengujian lokal belum mencakup audit OWASP menyeluruh.
