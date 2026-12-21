# Analisis tugas 3 dan 4

## Tugas 3 — Validasi dan penanganan kesalahan

### Urutan pemeriksaan

1. [ApiContext](app/Http/Middleware/ApiContext.php) membuat UUID untuk setiap permintaan `/api/*`. Server menggunakan ID baru meskipun klien mengirim `X-Request-ID`.
2. Laravel menentukan IP klien berdasarkan alamat koneksi dan daftar reverse proxy tepercaya. Pembatas login memeriksa kuota sebelum validasi. Pada endpoint terproteksi, Sanctum memeriksa token sebelum pembatas per pengguna.
3. [FormRequest](app/Http/Requests) membaca body untuk login, POST dan PUT. Daftar pengajuan membaca query string. Pada PUT, policy memeriksa akses ke pengajuan sebelum memvalidasi kolom.
4. Controller meneruskan data hasil `validated()` ke service. Server menentukan pemilik pengajuan dari identitas pengguna. API menolak kolom `user_id` dan `is_admin` dari klien.
5. Saat PUT, [PengajuanService](app/Services/PengajuanService.php) membuka transaksi SQLite `IMMEDIATE` dan membaca ulang status setelah memperoleh kunci tulis. Jika perubahan status melanggar aturan, service melempar `ValidationException` dan transaksi dibatalkan.

Contoh perbedaan antara 403 dan 422

- Siti mencoba mengubah pengajuan Budi. [Policy](app/Policies/PengajuanPolicy.php) menolak akses dengan 403.
- Budi mencoba menyetujui pengajuannya sendiri. Budi dapat membuka pengajuan itu, tetapi [aturan status](app/Enums/PengajuanStatus.php) menolak keputusan tersebut dengan 422.
- Admin menyetujui pengajuan berstatus `diajukan` dengan data lengkap dan valid. API mengembalikan 200. Perubahan berikutnya terhadap pengajuan final menghasilkan 422.

### Respons kesalahan

[Handler global](bootstrap/app.php) meneruskan exception API ke [ApiErrors](app/Exceptions/ApiErrors.php). Respons berikut berasal dari pengujian PUT dengan jam mulai 09:00 dan jam selesai 08:00.

```json
{
  "message": "Validasi gagal.",
  "error_code": "VALIDATION_ERROR",
  "request_id": "853190e0-3ea8-430a-8f70-eca47ad89c04",
  "errors": {
    "jam_selesai": [
      "The jam selesai field must be a date after jam mulai."
    ]
  }
}
```

Pesan umum menggunakan bahasa Indonesia. Pesan validasi per kolom mengikuti bahasa Laravel. Klien dapat menggunakan `error_code` dan nama kolom di `errors` untuk menentukan tindakan.

| HTTP | Kode | Tindakan klien |
|---|---|---|
| 401 | UNAUTHENTICATED | Periksa kredensial atau login kembali. |
| 403 | FORBIDDEN | Gunakan pengajuan yang dapat diakses. |
| 404 | NOT_FOUND | Periksa ID dan endpoint. Data yang dihapus secara logis juga menghasilkan 404. |
| 405 | METHOD_NOT_ALLOWED | Periksa metode HTTP. |
| 413 | PAYLOAD_TOO_LARGE | Kurangi ukuran permintaan. |
| 422 | VALIDATION_ERROR | Perbaiki kolom dalam `errors`. |
| 429 | RATE_LIMITED | Tunggu sesuai jumlah detik pada header `Retry-After`. |
| 500 | REQUEST_FAILED | Gunakan ID permintaan untuk menelusuri log. |

### Kuota login pada jaringan bersama

[AppServiceProvider](app/Providers/AppServiceProvider.php) membentuk kunci kuota dari IP dan hash email. Sistem memangkas spasi di tepi email dan mengubah huruf menjadi huruf kecil sebelum menghitung hash. Tujuannya agar variasi penulisan email memakai kuota yang sama.

| Batas per menit | Alasan |
|---|---|
| 5 per pasangan email dan IP | Pengguna lain di jaringan yang sama tetap memiliki kuota masing-masing. |
| 10 per email lintas IP | Percobaan dari beberapa IP tetap dihitung untuk akun yang sama. |
| 60 per IP secara default | Semua permintaan login dari satu alamat berbagi batas gabungan, termasuk permintaan tanpa email. |

Jika seluruh kuota IP habis, semua akun di IP tersebut dapat menerima 429. Sesuaikan `LOGIN_PER_IP` dengan beban jaringan. Batas 60 permintaan per menit setelah autentikasi menggunakan ID pengguna dan berlaku terpisah dari kuota login.

Pada NAT, beberapa pengguna dapat memiliki satu IP publik. Pada reverse proxy, Laravel dapat membaca IP asal dari `X-Forwarded-For` jika pengirim langsung terdaftar dalam `TRUSTED_PROXIES`. Daftar kosong membuat Laravel memakai alamat koneksi langsung. Lihat [panduan konfigurasi](README.md#batas-login-dan-proxy).

### Korelasi respons dengan log

Dalam [pengujian curl](docs/hasil-curl.png), upaya login keenam Budi menghasilkan respons berikut. Nilai `Retry-After` bergantung pada sisa waktu kuota.

```http
HTTP/1.1 429 Too Many Requests
Retry-After: 56
X-Request-ID: 6f326de8-bf01-4e92-bdad-7d24180d5d71
```

```json
{
  "message": "Terlalu banyak permintaan.",
  "error_code": "RATE_LIMITED",
  "request_id": "6f326de8-bf01-4e92-bdad-7d24180d5d71",
  "errors": {}
}
```

`Log::shareContext()` membagikan ID sebelum middleware meneruskan permintaan. Bandingkan `X-Request-ID` pada header, `request_id` pada body kesalahan dan `context.request_id` pada log JSON. Ketiganya harus sama. Saat permintaan berakhir, `terminate()` membersihkan ID dan mempertahankan konteks lain.

`ApiErrors` mencatat kejadian `api.error` dengan level `warning` untuk 4xx dan `error` untuk 5xx. Konteks juga memuat `user_id`, `endpoint`, `method`, `status`, `exception` dan `error_code`. Sebelum autentikasi, `user_id` dapat bernilai `null`. Handler memakai pola rute dan menghindari pencatatan body, token, kata sandi serta pesan SQL mentah.

## Tugas 4 — Pagination, filtering dan sorting

Contoh permintaan pengguna yang sudah login

```http
GET /api/pengajuan?status=diajukan&sort=created_at&order=desc&page=1&per_page=10
```

1. [IndexPengajuanRequest](app/Http/Requests/IndexPengajuanRequest.php) memeriksa status, kolom pengurutan, arah, nomor halaman dan ukuran halaman. Nilai di luar [batas parameter](README.md#pencarian) menghasilkan 422.
2. Scope `visibleTo` membatasi query ke data pemilik. Admin dapat melihat semua pengajuan aktif. Eloquent mengecualikan data yang dihapus secara logis.
3. Service menambahkan filter status sebelum menghitung jumlah data. Nilai `meta.total` mengikuti hak akses dan filter pengguna.
4. Eloquent mengikat nilai filter sebagai parameter. Daftar kolom yang diizinkan membatasi nama kolom dinamis pada `orderBy`.
5. Jika nilai urutan utama sama, service mengurutkan ID secara menurun. Urutan halaman konsisten selama kumpulan data tetap sama.
6. Paginator menghasilkan `data`, `links` dan `meta`. Tautan halaman membawa parameter yang sudah divalidasi.

Pagination berbasis offset mendukung nomor halaman dan jumlah total. Halaman yang jauh dapat memerlukan pemindaian lebih banyak baris. Batas 100 data per halaman membatasi ukuran respons. Indeks gabungan mendukung pencarian berdasarkan pemilik atau status dan waktu pembuatan.

### Pencegahan N+1

[PengajuanResource](app/Http/Resources/PengajuanResource.php) membaca kolom yang sudah tersedia, termasuk `user_id` dan `ruangan_id`. Proses serialisasi tidak memerlukan pencarian pengguna atau ruangan per baris. Eloquent memblokir lazy loading pada koleksi model di lingkungan `local` dan `testing`.

[Tes regresi](tests/Feature/PengajuanTest.php) menyediakan 100 pengajuan Budi dan satu pengajuan Siti. Tes memakai simulasi autentikasi Sanctum dan cache dalam memori.

| Pengguna | Total yang terlihat | Query untuk 1 baris | Query untuk 100 baris |
|---|---:|---:|---:|
| Budi | 100 | 2 | 2 |
| Admin | 101 | 2 | 2 |

Query pertama menghitung total. Query kedua mengambil data halaman. Permintaan dengan token asli dan cache database juga dapat menjalankan query autentikasi dan pembatasan permintaan.

### Rencana query SQLite

[Tes data demo](tests/Feature/DemoPengajuanTest.php) menjalankan endpoint pada 3.600 pengajuan di 36 bulan. Tes memeriksa jumlah query dan menjalankan `EXPLAIN QUERY PLAN` pada SQL pengambilan halaman beserta parameter aslinya. Pengukuran memakai halaman kedua dengan urutan `created_at DESC, id DESC`.

| Skenario | Total terlihat | Query untuk 1 / 100 baris | Indeks untuk mengambil halaman |
|---|---:|---:|---|
| Admin | 3.600 | 2 / 2 | `pengajuans_active_created` |
| Admin, status diajukan | 900 | 2 / 2 | `pengajuans_status_created_at_index` |
| Budi | 1.800 | 2 / 2 | `pengajuans_user_id_created_at_index` |
| Siti, status diajukan | 450 | 2 / 2 | `pengajuans_active_owner_status` |

Sebelum [migrasi indeks](database/migrations/2026_12_22_000000_index_active_pengajuan_lists.php), SQLite memindai tabel dan membuat B-tree sementara untuk mengurutkan daftar admin. Setelah migrasi, SQLite membaca indeks aktif sesuai urutan. Untuk filter pemilik dan status, SQLite kini mencari kedua nilai melalui satu indeks. Dua indeks baru hanya memuat baris dengan `deleted_at IS NULL`.

Hasil ini berlaku untuk urutan bawaan di SQLite yang diuji. Pengurutan lain, seperti `tanggal`, dapat memakai rencana berbeda. Jumlah query yang tetap mencegah pola N+1 pada jalur ini. Waktu pencarian masih dipengaruhi ukuran data, offset dan cache.

Jalankan pemeriksaan khusus dari direktori proyek.

```bash
php artisan test --filter=AuthTest
php artisan test --filter=test_request_id_is_shared
php artisan test --filter=test_list_uses_two_queries
php artisan test --filter=DemoPengajuanTest
```
