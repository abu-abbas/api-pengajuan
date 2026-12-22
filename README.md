# API pengajuan peminjaman ruang rapat

Pengguna bisa mengajukan peminjaman ruang rapat, mengubah pengajuan sendiri, dan memantau statusnya. Admin bisa melihat semua pengajuan serta menyetujui atau menolaknya. REST API ini menggunakan Laravel 13, Sanctum, dan SQLite.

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
- [Rekap peminjaman 2026 di SQLite](#rekap-peminjaman-2026-di-sqlite)
- [Analisis tugas 3 dan 4](jawaban_analisis.md)

## Instalasi lokal

Siapkan Git, Composer 2, dan PHP 8.4.1 atau versi 8.x yang lebih baru. Aktifkan ekstensi PDO SQLite, mbstring, XML, DOM, dan cURL. Untuk menjalankan `php artisan dev`, pasang juga Node.js LTS terbaru beserta npm.

### Instalasi pertama

Buka terminal di folder tempat Anda ingin menyimpan proyek. Di Windows, gunakan Git Bash atau PowerShell.

```bash
git clone https://github.com/abu-abbas/api-pengajuan.git
cd api-pengajuan
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
```

Jika Laravel bertanya apakah Anda ingin membuat database SQLite, pilih **Yes**. Laravel akan membuat `database/database.sqlite`, menjalankan migrasi, dan mengisi [data demo](#data-demo-lintas-tahun).

### Menjalankan API

Jalankan server dan pemroses antrean dari folder `api-pengajuan`.

```bash
php artisan dev
```

Saat pertama kali dijalankan, npm mungkin meminta izin untuk memasang paket pendukung. Ketik `y` lalu tekan Enter.

Biarkan terminal tetap terbuka. Buka <http://127.0.0.1:8000/up> di browser. Jika server merespons dengan HTTP 200, Anda bisa [mencoba API di Postman](#postman) dengan `base_url` bernilai `http://127.0.0.1:8000/api`.

Jika hanya ingin mencoba API tanpa Node.js, gunakan `php artisan serve` sebagai pengganti `php artisan dev`. Untuk menjalankan API lagi, cukup ulangi perintah yang Anda pilih.

## Data demo lintas tahun

Jika database lokal sudah ada, jalankan `php artisan migrate --seed` untuk menambahkan indeks dan mengisi data demo. Gunakan lingkungan `local` atau `testing`.

Pada database baru, [DatabaseSeeder](database/seeders/DatabaseSeeder.php) menjalankan tiga seeder dalam satu transaksi. Anda bisa langsung mencoba API dengan **3 pengguna, 10 ruangan, dan 3.600 pengajuan**.

| Peran | Email | Kata sandi awal |
|---|---|---|
| Admin | admin@instansi.go.id | password |
| Pengguna | budi@instansi.go.id | password |
| Pengguna | siti@instansi.go.id | password |

- [UserSeeder](database/seeders/UserSeeder.php) menambahkan tiga akun dalam satu query. Jika email sudah terdaftar, seeder mempertahankan kata sandi dan peran akun tersebut.
- [RuanganSeeder](database/seeders/RuanganSeeder.php) membuat Ruang A sampai J dengan kapasitas 8–80 orang. Tiap ruangan memiliki 360 pengajuan.
- [PengajuanSeeder](database/seeders/PengajuanSeeder.php) membuat 100 pengajuan per bulan selama 36 bulan. Tahun acuan mengikuti waktu Jakarta saat pengisian pertama. Jadwal kegiatan dimulai pada 1 Januari tahun sebelumnya dan berakhir pada 31 Desember tahun berikutnya.

| Pemilik | Draft | Diajukan | Disetujui | Ditolak | Total |
|---|---:|---:|---:|---:|---:|
| Budi | 450 | 450 | 450 | 450 | 1.800 |
| Siti | 450 | 450 | 450 | 450 | 1.800 |
| Total | 900 | 900 | 900 | 900 | 3.600 |

Jika Anda pertama kali menjalankan seeder pada 2026, data mencakup 2025–2027. Setiap tahun berisi 1.200 pengajuan. Data lama bisa dipakai untuk menguji pencarian. Untuk POST dan PUT, pilih tanggal hari ini atau setelahnya.

Saat dijalankan ulang, seeder mencari judul yang diawali `[Demo Rapat] `, termasuk pada pengajuan yang sudah dihapus dengan soft delete. Selama masih ada satu judul dengan awalan itu, seeder tidak membuat ulang pengajuan demo. Rentang tahun tetap sama, perubahan tersimpan, dan pengajuan yang dihapus tidak muncul kembali. Pengajuan lain bisa menambah jumlah hasil pencarian.

### Uji pagination dan N+1

Di Postman, jalankan **Login admin**, lalu gunakan `{{token_admin}}` sebagai Bearer Token. Sebelum menambahkan pengajuan lain, bandingkan baris terakhir halaman 12 dengan baris pertama halaman 13.

```http
GET {{base_url}}/pengajuan?sort=tanggal&order=asc&per_page=100&page=12
GET {{base_url}}/pengajuan?sort=tanggal&order=asc&per_page=100&page=13
```

Jika diurutkan berdasarkan `tanggal` kegiatan, halaman 12 berakhir pada 31 Desember dan halaman 13 dimulai pada 1 Januari. Bandingkan halaman 24 dan 25 untuk melihat pergantian tahun berikutnya.

Untuk menghitung query dan memeriksa indeks SQLite, jalankan tes ini dari direktori proyek.

```bash
php artisan test --filter=DemoPengajuanTest
```

Tes membuat 3.600 pengajuan di SQLite dalam memori, lalu membandingkan jumlah query untuk halaman berisi 1 dan 100 baris. Dengan atau tanpa filter status, pagination tetap memakai dua query. Query pertama menghitung total pengajuan dan query kedua mengambil isi halaman. Lihat [hasil EXPLAIN QUERY PLAN](jawaban_analisis.md#rencana-query-sqlite) untuk urutan bawaan `created_at DESC, id DESC`.

## Rekap peminjaman 2026 di SQLite

[jawaban_sql.sql](jawaban_sql.sql) menghitung pengajuan berstatus `disetujui` per ruangan dari 1 Januari hingga 31 Desember 2026. Ruangan tanpa pengajuan yang sesuai tetap muncul dengan jumlah 0.

Soal menggunakan tabel `pengajuan_ruangans`, sedangkan aplikasi menggunakan `pengajuans`. Untuk mencoba query dengan data demo, buka SQLite dari direktori proyek.

```bash
sqlite3 -readonly database/database.sqlite
```

Di terminal SQLite, salin pengajuan yang belum dihapus ke tabel sementara. Tabel dan indeksnya akan hilang saat sesi berakhir.

```sql
CREATE TEMP TABLE pengajuan_ruangans (
    id INTEGER PRIMARY KEY,
    ruangan_id INTEGER NOT NULL,
    status TEXT NOT NULL,
    tanggal TEXT NOT NULL
);

INSERT INTO pengajuan_ruangans
SELECT id, ruangan_id, status, tanggal
FROM pengajuans
WHERE deleted_at IS NULL;
```

Jalankan `.read jawaban_sql.sql` di sesi yang sama. Pada data demo 2025–2027, hasilnya 30 pengajuan per ruangan atau 300 untuk 10 ruangan. Pada keluaran `EXPLAIN QUERY PLAN`, cari baris `SEARCH p` yang menyebut indeks `idx_pengajuan_ruangan_status_tanggal`. SQLite tetap membaca semua ruangan agar ruangan tanpa peminjaman ikut tampil.

## Arsitektur

### Diagram pola arsitektur

Aplikasi ini memakai arsitektur berlapis (Layered Architecture). Controller menangani permintaan dan respons HTTP (Slim Controller), sementara service menjalankan aturan bisnis (Service Layer). Laravel menyediakan service melalui konstruktor controller. Untuk membaca atau menyimpan data di SQLite, service memakai model Eloquent.

Ikuti garis utuh untuk melihat alur utama. Garis putus-putus menunjukkan pemeriksaan izin, penyusunan respons, dan penanganan kesalahan.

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

| Operasi | Alur permintaan |
|---|---|
| Daftar | `IndexPengajuanRequest` memvalidasi filter. Service membatasi hasil dengan `visibleTo` sebelum pagination. Resource menyusun daftar dalam format JSON. |
| Detail | Laravel mengambil pengajuan lewat route model binding. Controller memeriksa izin `view`, lalu meneruskan model langsung ke resource. |
| Perubahan | Pada PUT, `PengajuanRequest` memeriksa izin `update` sebelum memvalidasi data. Di dalam transaksi, service membaca ulang status dan memeriksa aturan `PengajuanStatus`. |
| Penghapusan | Setelah controller memeriksa izin `delete`, service menjalankan soft delete. Controller mengembalikan HTTP 204. |

### Tanggung jawab komponen

| Komponen | Tanggung jawab |
|---|---|
| [Routes](routes/api.php) | Menentukan endpoint, autentikasi Sanctum dan pembatasan permintaan. |
| [ApiContext](app/Http/Middleware/ApiContext.php) | Membuat ID permintaan dan menyertakannya di log serta header respons. |
| [AppServiceProvider](app/Providers/AppServiceProvider.php) | Menetapkan kuota login dan mencegah lazy loading di lingkungan lokal dan pengujian. |
| [FormRequest](app/Http/Requests) | Memeriksa parameter dan isi permintaan. |
| [PengajuanPolicy](app/Policies/PengajuanPolicy.php) | Memeriksa hak akses untuk detail, perubahan dan penghapusan. |
| [Controller](app/Http/Controllers) | Meneruskan input yang valid ke service dan mengembalikan respons HTTP. |
| [Service](app/Services) | Mengelola token, kepemilikan, perubahan status, transaksi dan pencarian. |
| [Pengajuan](app/Models/Pengajuan.php) | Membatasi hasil pencarian sesuai pengguna dan menerapkan soft delete. |
| [PengajuanResource](app/Http/Resources/PengajuanResource.php) | Menentukan kolom yang boleh tampil. |
| [ApiErrors](app/Exceptions/ApiErrors.php) | Menghasilkan respons kesalahan JSON dan log terstruktur. |

Sesuai Tugas 1, aplikasi menyimpan pengajuan di tabel `pengajuans`. Foreign key menghubungkan setiap pengajuan ke tabel `users` dan `ruangans`. Saat ada perubahan, transaksi SQLite `IMMEDIATE` mengunci akses tulis sebelum service membaca ulang status pengajuan.

### Struktur direktori

Untuk menelusuri satu permintaan, mulai dari rute API, lalu buka controller dan service yang dipanggilnya.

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
├── lang/
│   └── id/
│       ├── pagination.php
│       └── validation.php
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
│   │   ├── PengajuanTest.php
│   │   └── ValidationLocaleTest.php
│   ├── Unit/
│   │   └── PengajuanStatusTest.php
│   └── TestCase.php
├── .env.example
├── artisan
├── composer.json
├── composer.lock
├── jawaban_analisis.md
├── jawaban_sql.sql
├── phpunit.xml
└── README.md
```

Composer memasang dependensi di `vendor/`. Aplikasi membaca konfigurasi lokal dari `.env`. Secara bawaan, aplikasi menyimpan data di `database/database.sqlite` dan menulis log ke `storage/logs/laravel.log`. Git mengabaikan semua berkas lokal ini.

## Kontrak API

Kirim `Content-Type: application/json` saat login, membuat pengajuan, atau mengubahnya. Semua endpoint API selain login memerlukan header `Authorization: Bearer <token>`. Token berlaku 120 menit. Logout hanya mencabut token yang dipakai untuk permintaan tersebut.

Middleware menambahkan header `X-Request-ID` ke setiap respons `/api/*` yang diprosesnya. Jika API mengembalikan 4xx atau 5xx, lihat [format kesalahan dan tindakan klien](jawaban_analisis.md#respons-kesalahan).

| Metode | Endpoint | Hasil sukses |
|---|---|---|
| POST | `/api/login` | 200, `token_type` dan `token` |
| POST | `/api/logout` | 204, token aktif dicabut |
| GET | `/api/pengajuan` | 200, `data`, `links` dan `meta` |
| POST | `/api/pengajuan` | 201, pengajuan baru dalam `data` |
| GET | `/api/pengajuan/{id}` | 200, detail dalam `data` |
| PUT | `/api/pengajuan/{id}` | 200, data lengkap setelah perubahan |
| DELETE | `/api/pengajuan/{id}` | 204, sistem mengisi `deleted_at` |

Untuk login, kirim `email` dan `password`. Saat membuat atau mengubah pengajuan lewat POST atau PUT, kirim kelima kolom wajib. Sertakan `status` jika perlu.

Server menetapkan pengguna yang login sebagai pemilik pengajuan baru. Jika Anda menyertakan `user_id` atau `is_admin` di body, API mengembalikan HTTP 422.

| Kolom | Aturan |
|---|---|
| `ruangan_id` | Bilangan bulat positif. ID harus terdaftar di tabel `ruangans`. |
| `judul_kegiatan` | Teks wajib, maksimal 255 karakter. |
| `tanggal` | Gunakan format YYYY-MM-DD. Pilih hari ini atau tanggal setelahnya menurut zona waktu Asia/Jakarta. |
| `jam_mulai`, `jam_selesai` | Format HH:mm. Jam selesai harus setelah jam mulai pada hari yang sama. |
| `status` (opsional) | Jika kolom ini tidak dikirim, POST menetapkan `draft` dan PUT mempertahankan status sebelumnya. |

### Bahasa pesan validasi

Instalasi baru memakai bahasa Indonesia untuk pesan validasi dan tautan halaman. Jika Anda sudah punya berkas `.env` dari versi sebelumnya, sesuaikan tiga nilai ini.

```dotenv
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID
```

Setelah mengubah `.env` di komputer lokal, jalankan `php artisan config:clear` dan mulai ulang server. `APP_FAKER_LOCALE` hanya mengatur data contoh yang dibuat Faker.

Untuk mencoba di Postman, jalankan **Login budi**, lalu **Budi • Batas data per halaman**. Permintaan `GET /api/pengajuan?per_page=101` menghasilkan HTTP 422. Pesan di `errors.per_page` berbunyi “Jumlah data per halaman harus antara 1 dan 100.”

Laravel mengambil [pesan validasi dan nama kolom](lang/id/validation.php) serta [label halaman](lang/id/pagination.php) dari folder `lang/id`. Saat menambahkan aturan validasi, sertakan terjemahannya di sana. Jika terjemahan tidak tersedia, Laravel bisa menampilkan kunci seperti `validation.required`.

### Aturan status

1. Buat pengajuan dengan status `draft` atau `diajukan`.
2. Pemilik atau admin bisa mengubah data dan beralih antara kedua status tersebut.
3. Hanya admin yang bisa mengubah `diajukan` menjadi `disetujui` atau `ditolak`. Kirim data lengkap lewat PUT.
4. Setelah admin mengambil keputusan, API menolak PUT berikutnya dengan HTTP 422. Pemilik atau admin masih bisa menghapus pengajuan dengan soft delete.

API belum memeriksa apakah jadwal peminjaman bentrok dengan pengajuan lain.

### Pencarian

| Parameter | Nilai yang diizinkan | Nilai awal |
|---|---|---|
| `status` | Salah satu dari empat status | Semua status |
| `sort` | `created_at`, `tanggal`, `jam_mulai`, `status` | `created_at` |
| `order` | `asc`, `desc` | `desc` |
| `page` | 1–100000 | 1 |
| `per_page` | 1–100 | 10 |

## Postman

1. Ikuti [panduan instalasi lokal](#instalasi-lokal) untuk menjalankan API di komputer yang sama dengan Postman Desktop. Jika API berjalan di server lain, pastikan Postman bisa mengaksesnya.
2. Klik **Import**. Pilih [collection](postman/Pengajuan.postman_collection.json) dan [environment](postman/Lokal.postman_environment.json).
3. Pilih environment **Pengajuan - Lokal**. Jika alamat server berbeda, ubah `base_url` dari `http://127.0.0.1:8000/api` ke alamat server Anda. Akhiri alamat dengan `/api` tanpa garis miring tambahan.
4. Buka collection **API Pengajuan Ruang Rapat**. Pilih **Run collection**, lalu jalankan satu iterasi sesuai urutan folder.

Runner melakukan login sekali untuk setiap akun demo dan menyimpan token Budi, Siti, dan admin secara terpisah. Saat Budi membuat draft, skrip memilih tanggal besok menurut waktu Jakarta dan menyimpan ID pengajuan. Di akhir pengujian, runner menghapus pengajuan uji dengan soft delete dan mencabut ketiga token.

Satu iterasi mencakup **19 permintaan dan 34 pemeriksaan**. Beberapa skenario menguji cara API menolak permintaan. Untuk skenario ini, respons 401, 403, 422, atau 404 memang diharapkan. Jika menerima 429, tunggu sesuai jumlah detik di header `Retry-After`.

| Variabel environment | Penggunaan |
|---|---|
| `base_url`, `ruangan_id` | Alamat API dan ID ruangan. Gunakan ID ruangan yang sudah ada. |
| `email_*`, `password_*` | Kredensial pengguna demo. Sesuaikan jika kata sandi lokal sudah berubah. |
| `token_budi`, `token_siti`, `token_admin` | Skrip mengisi token setelah login dan membersihkannya setelah logout berhasil. |
| `tanggal`, `pengajuan_id` | Skrip mengisi tanggal saat membuat draft dan mengambil ID dari respons HTTP 201. |

Untuk mencoba alur Budi secara manual, kirim **Login budi**, lalu **Budi • Buat draft**. Buka **Budi • Lihat detail** untuk memeriksa draft sebelum menjalankan **Budi • Kirim pengajuan**. Akhiri dengan **Logout budi**. Simpan token hanya di lingkungan lokal.

## Contoh curl

Jalankan perintah ini secara berurutan dalam satu sesi Bash dengan akun lokal Budi. Skrip memakai PHP untuk membaca JSON dan menentukan tanggal besok.

```bash
BASE=http://127.0.0.1:8000/api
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

Server memeriksa kuota IP pada setiap permintaan ke `POST /api/login`. Login yang berhasil, gagal, atau tidak lolos validasi ikut dihitung. Dua batas tambahan berlaku jika email di body berupa teks yang tidak kosong. Saat salah satu kuota habis, API mengembalikan HTTP 429. Header `Retry-After` menunjukkan berapa detik Anda perlu menunggu sebelum mencoba lagi.

| Cakupan | Batas per menit |
|---|---:|
| Satu pasangan email dan IP | 5 |
| Satu email dari semua IP | 10 |
| Semua permintaan dari satu IP | 60 secara bawaan. Ubah lewat `LOGIN_PER_IP`. |

Setelah login, tiap ID pengguna mendapat kuota 60 permintaan per menit untuk semua endpoint yang memerlukan autentikasi, termasuk logout. Semua token milik satu akun berbagi kuota ini.

### Jaringan kantor dengan NAT

Di kantor yang memakai NAT atau forward proxy, server bisa melihat satu IP publik untuk beberapa perangkat. Misalnya, Budi sudah mencoba login lima kali dari IP kantor. Siti masih bisa login dari IP yang sama selama kuota emailnya dan kuota bersama untuk IP kantor belum habis. Sesuaikan `LOGIN_PER_IP` dengan jumlah pengguna dan kapasitas server.

### Reverse proxy

Untuk koneksi langsung, biarkan `TRUSTED_PROXIES` kosong. Jika Anda mengelola reverse proxy, masukkan alamat IP proxy yang terhubung ke aplikasi. Jika permintaan melewati beberapa proxy tepercaya, cantumkan alamat masing-masing seperti pada contoh `.env` untuk dua proxy ini.

```dotenv
TRUSTED_PROXIES=192.0.2.10,192.0.2.11
LOGIN_PER_IP=60
```

1. Ganti setiap IP contoh dengan satu alamat IPv4 atau IPv6. [Konfigurasi proxy](config/trustedproxy.php) mengabaikan wildcard, CIDR, dan nama host.
2. Atur proxy terluar agar menimpa `X-Forwarded-For` dengan IP koneksi klien. Proxy berikutnya menambahkan IP pengirim ke rantai tersebut.
3. Daftarkan hanya proxy yang Anda kelola dan percaya. [Middleware](bootstrap/app.php) hanya memercayai header `X-Forwarded-For`. Laravel mengabaikannya jika pengirim langsung tidak ada dalam daftar.
4. Jalankan `php artisan config:clear` di lingkungan lokal atau `php artisan config:cache` di produksi. Mulai ulang proses server yang masih memakai konfigurasi lama.

Jalankan `php artisan test --filter=AuthTest` untuk menguji kedua skenario dengan IP simulasi. Periksa juga konfigurasi proxy di jaringan tempat aplikasi akan berjalan.

## Penelusuran log

Salin nilai `X-Request-ID` dari header respons di Postman, lalu cari nilainya di `storage/logs/laravel.log`. Jika terjadi kesalahan, Anda juga bisa mengambil ID yang sama dari `request_id` di body JSON.

Sebelum meneruskan permintaan `/api/*`, middleware `ApiContext` membuat UUID di server. Selama permintaan itu diproses, semua channel log Laravel memakai nilai `context.request_id` yang sama.

Untuk mencobanya, jalankan perintah ini di terminal server lokal. Skrip mengirim `GET /api/pengajuan` tanpa token, mengambil ID dari respons 401, lalu mencari entri log yang cocok.

```bash
REQUEST_ID=$(curl -sS -D - -o /dev/null http://127.0.0.1:8000/api/pengajuan |
  awk 'tolower($1) == "x-request-id:" {sub(/\r$/, "", $2); print $2}')
test -n "$REQUEST_ID" && grep -F "$REQUEST_ID" storage/logs/laravel.log
```

`ApiErrors` mencatat kesalahan sebagai `api.error`. Respons yang berhasil tetap memiliki ID meskipun aplikasi tidak menulis log. Setelah permintaan selesai, middleware membersihkan ID tersebut sehingga perintah Artisan yang berjalan terpisah tidak mewarisinya.

## Pengujian

Pengujian lokal memakai Laravel 13.48.0 dan SQLite. PHPUnit menjalankan tes di database dalam memori. Newman dan curl mengakses server uji dengan database terpisah.

| Pemeriksaan | Hasil | Cakupan |
|---|---|---|
| [Unit](tests/Unit) | 9 tes, 9 assertion lulus | Perubahan status dan keputusan admin |
| [Feature](tests/Feature) | 32 tes, 281 assertion lulus | CRUD, token, hak akses, validasi, terjemahan, proxy, kuota, ID log, indeks, query dan data lintas tahun |
| Postman melalui Newman | 19 permintaan, 34 pemeriksaan lulus | Alur tiga pengguna dan respons penolakan |
| curl | 21 permintaan sesuai harapan | Hak akses, keputusan, logout, IP bersama dan kecocokan ID log |

Dalam uji regresi, delapan kesalahan disimulasikan satu per satu pada salinan kode terpisah. Setiap kesalahan membuat tes terkait gagal.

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

Tes [pencegahan N+1](jawaban_analisis.md#pencegahan-n1) memeriksa bahwa pagination memakai dua query untuk halaman berisi 1 maupun 100 baris. Saat Anda memakai token asli dan cache database, autentikasi dan pembatasan permintaan bisa menambah jumlah query.

### Bukti pengujian curl

Dalam satu menit, Budi berhasil login sekali lalu gagal empat kali. Server menolak percobaan keenam dengan 429. Siti tetap bisa login dari IP yang sama. Pada tangkapan layar, ID permintaan di header, body, dan log cocok.

![Transkrip pengujian curl](docs/hasil-curl.png)

## Keamanan

Aplikasi ini mengacu pada [OWASP API Security Top 10 2023](https://owasp.org/API-Security/editions/2023/en/0x11-t10/). Pengujian lokal belum mencakup audit OWASP menyeluruh.

| Risiko | Kontrol |
|---|---|
| API1 dan API5, akses objek dan fungsi | Policy memeriksa kepemilikan, sedangkan scope membatasi daftar sesuai hak akses. Service memeriksa peran pengguna sebelum menerima keputusan. |
| API2, autentikasi | Laravel menyimpan hash kata sandi. Sanctum membatasi umur token hingga 120 menit. Logout mencabut token yang dipakai. |
| API3, akses properti | Server menentukan pemilik dan menolak input `user_id` serta `is_admin`. Resource membatasi kolom yang muncul dalam respons. |
| API4 dan API6, penggunaan sumber daya | Login memakai [batas berlapis](#batas-login-dan-proxy). Endpoint terproteksi dibatasi 60 kali per menit per pengguna. |
| API8, konfigurasi | Mode debug dan akses lintas origin melalui CORS dinonaktifkan. Respons API memakai `no-store` dan `nosniff`. |
| API9, inventaris | Periksa endpoint dengan `php artisan route:list --path=api`. |

Sebelum menjalankan aplikasi di produksi, periksa pengaturan keamanan di lingkungan tujuan.

- Gunakan HTTPS dan arahkan document root ke `public/`.
- Tetapkan `APP_ENV=production` dan `APP_DEBUG=false`.
- Simpan kunci dan database di lokasi yang tidak bisa diakses publik.
- Batasi ukuran permintaan di reverse proxy.
- Batasi akses ke log dan atur rotasinya.
- Jalankan `composer audit --locked` dengan akses ke layanan advisori Packagist.
