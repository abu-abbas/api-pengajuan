# Analisis tugas 3 dan 4

## Tugas 3 — Validasi dan penanganan kesalahan

### Urutan pemeriksaan

1. [ApiContext](app/Http/Middleware/ApiContext.php) membuat UUID baru untuk setiap request via `/api/*`, termasuk saat request sudah memiliki `X-Request-ID`.
2. Middleware menentukan IP client dari alamat koneksi dan daftar reverse proxy. Untuk login, middleware memeriksa kuota sebelum memvalidasi data. Pada endpoint yang memerlukan autentikasi, Sanctum memeriksa token lebih dulu agar Laravel bisa menghitung kuota per pengguna.
3. [FormRequest](app/Http/Requests) membaca payload login saat pengajuan POST dan PUT dari body. Untuk daftar pengajuan, parameter berasal dari query string. Pada PUT, policy memeriksa izin pengguna sebelum Laravel memvalidasi kolom.
4. Controller meneruskan hasil `validated()` ke service. Saat membuat pengajuan, service menetapkan pengguna yang login sebagai pemilik. API menolak kolom `user_id` dan `is_admin` dari client.
5. Saat terima request PUT, [PengajuanService](app/Services/PengajuanService.php) open transaction SQLite `IMMEDIATE`. Setelah mendapat key, service membaca ulang status pengajuan. Jika perubahan status tidak lolos validasi, service akan mereturn `ValidationException` dan Aplikasi akan membatalkan transaksi.

Pada PUT, kode 403 berarti pengguna tidak memiliki izin untuk mengubah pengajuan. Kode 422 berarti pengguna memiliki izin, tetapi data atau perubahan statusnya tidak lolos validasi.

- Siti mencoba mengubah pengajuan Budi. [Policy](app/Policies/PengajuanPolicy.php) menolak akses Siti dengan error code 403.
- Budi bisa mengubah pengajuannya sendiri. Namun, saat ia mencoba menyetujuinya, [aturan status](app/Enums/PengajuanStatus.php) menolak perubahan itu dengan 422.
- Admin menyetujui pengajuan berstatus `diajukan` dan mengirim data yang sudah valid. API mengembalikan 200. Jika admin mencoba mengubahnya lagi, API mengembalikan 422 karena keputusan sudah final.

### Respons kesalahan

[Handler global](bootstrap/app.php) meneruskan exception API ke [ApiErrors](app/Exceptions/ApiErrors.php). Dalam pengujian PUT ini, jam selesai (08:00) mendahului jam mulai (09:00). API menandai kolom yang perlu diperbaiki.

```json
{
  "message": "Validasi gagal.",
  "error_code": "VALIDATION_ERROR",
  "request_id": "a594df5a-03b1-454c-83ba-8e0d5f47a092",
  "errors": {
    "jam_selesai": [
      "Jam selesai harus setelah jam mulai."
    ]
  }
}
```

Dengan [pengaturan bahasa bawaan](README.md#bahasa-pesan-validasi), API menampilkan pesan umum dan pesan per kolom dalam bahasa Indonesia. Nama kolom pada respons tetap sama dengan nama kolom yang dikirim. Agar client bisa menentukan tindakan tanpa bergantung pada bahasa pesan, gunakan `error_code` dan nama kolom di `errors`.

| HTTP | Kode | Tindakan client |
|---|---|---|
| 401 | UNAUTHENTICATED | Periksa kredensial atau login kembali. |
| 403 | FORBIDDEN | Pastikan akun Anda punya izin untuk mengakses pengajuan tersebut. |
| 404 | NOT_FOUND | Periksa ID dan endpoint. Pengajuan yang sudah dihapus dengan soft delete juga menghasilkan 404. |
| 405 | METHOD_NOT_ALLOWED | Periksa metode HTTP. |
| 413 | PAYLOAD_TOO_LARGE | Kurangi ukuran permintaan. |
| 422 | VALIDATION_ERROR | Perbaiki kolom dalam `errors`. |
| 429 | RATE_LIMITED | Tunggu selama jumlah detik yang tertera di header `Retry-After`. |
| 500 | REQUEST_FAILED | Gunakan ID permintaan untuk menelusuri log. |

### Kuota login pada jaringan bersama

[AppServiceProvider](app/Providers/AppServiceProvider.php) menggunakan IP dan hash email untuk menentukan kuota login. Sebelum menghitung hash, aplikasi menghapus spasi di awal dan akhir alamat, lalu mengubah semua huruf menjadi huruf kecil. Variasi penulisan itu tetap memakai kuota yang sama.

| Batas per menit | Alasan |
|---|---|
| 5 per pasangan email dan IP | Jika Budi menghabiskan kuotanya, Siti masih punya kuota sendiri di IP yang sama. |
| 10 per email lintas IP | Semua percobaan untuk akun yang sama tetap dihitung meski pengguna berganti IP. |
| 60 per IP secara bawaan | Semua permintaan login dari satu IP berbagi kuota ini, termasuk permintaan tanpa email. |

Jika kuota bersama habis, setiap akun yang mencoba login dari IP itu bisa menerima 429. Sesuaikan `LOGIN_PER_IP` dengan beban jaringan. Setelah login, tiap ID pengguna mendapat kuota terpisah sebanyak 60 permintaan per menit.

Di jaringan dengan NAT, beberapa pengguna bisa berbagi satu IP publik. Jika aplikasi berada di belakang reverse proxy, Laravel bisa membaca IP asal dari `X-Forwarded-For`. Syaratnya, IP pengirim langsung harus terdaftar di `TRUSTED_PROXIES`. Jika daftar ini kosong, Laravel memakai IP koneksi langsung. Lihat [panduan konfigurasi](README.md#batas-login-dan-proxy).

### Korelasi respons dengan log

Dalam [pengujian curl](docs/hasil-curl.png), server menolak percobaan login keenam Budi. Nilai `Retry-After` menunjukkan berapa detik Budi perlu menunggu sebelum mencoba lagi.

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

Cocokkan `X-Request-ID` di header respons dengan `request_id` di body kesalahan dan `context.request_id` di log JSON. Ketiganya harus sama.

Sebelum middleware meneruskan permintaan, `Log::shareContext()` membagikan ID ke semua channel log. Setelah permintaan selesai, `terminate()` menghapus ID itu dan mempertahankan konteks lain.

`ApiErrors` mencatat `api.error` pada level `warning` untuk 4xx dan `error` untuk 5xx. Setiap entri memuat `user_id`, `endpoint`, `method`, `status`, `exception`, dan `error_code`. Sebelum autentikasi, `user_id` bisa bernilai `null`. Handler mencatat pola rute tanpa menyimpan body, token, kata sandi, atau pesan SQL mentah.

## Tugas 4 — Pagination, filtering dan sorting

Setelah login, pengguna bisa meminta halaman pertama berisi 10 pengajuan terbaru yang berstatus diajukan.

```http
GET /api/pengajuan?status=diajukan&sort=created_at&order=desc&page=1&per_page=10
```

1. [IndexPengajuanRequest](app/Http/Requests/IndexPengajuanRequest.php) memeriksa status, kolom dan arah pengurutan, nomor halaman, serta jumlah baris per halaman. Nilai di luar [batas parameter](README.md#pencarian) menghasilkan 422.
2. Scope `visibleTo` membatasi hasil ke pengajuan milik pengguna yang login. Admin bisa melihat semua pengajuan aktif. Eloquent mengecualikan pengajuan yang sudah dihapus dengan soft delete.
3. Service menerapkan filter status sebelum menghitung total. Karena itu, `meta.total` hanya menghitung pengajuan yang bisa dilihat pengguna dan sesuai dengan filter.
4. Eloquent mengikat nilai filter sebagai parameter. Untuk `orderBy`, service hanya memakai nama kolom yang lolos validasi.
5. Jika dua pengajuan memiliki nilai yang sama pada kolom pengurutan, service menampilkan ID yang lebih besar lebih dulu. Selama datanya tetap, urutan hasil antarhalaman juga tetap.
6. Paginator mengembalikan `data`, `links`, dan `meta`. Tautan ke halaman lain mempertahankan parameter yang sudah divalidasi.

Pagination berbasis offset memudahkan pengguna memilih nomor halaman dan melihat jumlah total pengajuan. Semakin jauh halaman yang diminta, semakin banyak baris yang mungkin perlu dipindai SQLite. API membatasi respons hingga 100 pengajuan per halaman. Indeks gabungan membantu SQLite mencari pengajuan berdasarkan pemilik atau status dan mengurutkannya menurut waktu pembuatan.

### Pencegahan N+1

Saat menyusun JSON, [PengajuanResource](app/Http/Resources/PengajuanResource.php) langsung membaca `user_id` dan `ruangan_id` dari baris pengajuan. API tidak perlu mencari pengguna atau ruangan untuk setiap baris. Di lingkungan `local` dan `testing`, Eloquent memblokir lazy loading pada koleksi model.

[Tes regresi](tests/Feature/PengajuanTest.php) memakai 100 pengajuan Budi dan satu pengajuan Siti. Tes ini menyimulasikan autentikasi Sanctum dan memakai cache dalam memori agar jumlah query pagination bisa diukur secara terpisah.

| Pengguna | Total yang terlihat | Query untuk 1 baris | Query untuk 100 baris |
|---|---:|---:|---:|
| Budi | 100 | 2 | 2 |
| Admin | 101 | 2 | 2 |

Untuk Budi maupun admin, query pertama menghitung total pengajuan dan query kedua mengambil isi halaman. Jumlahnya tetap saat ukuran halaman naik dari 1 ke 100 baris. Jika Anda menggunakan token asli dan cache database, autentikasi dan pembatasan permintaan bisa menambah query.

### Rencana query SQLite

[Tes data demo](tests/Feature/DemoPengajuanTest.php) mengulangi pengukuran dengan 3.600 pengajuan yang tersebar dalam 36 bulan. Tes meminta halaman kedua dengan urutan `created_at DESC, id DESC`, lalu menghitung query. Untuk mengetahui indeks yang dipakai SQLite, tes menjalankan `EXPLAIN QUERY PLAN` pada query pengambilan halaman dengan parameter aslinya.

| Skenario | Total terlihat | Query untuk 1 / 100 baris | Indeks untuk mengambil halaman |
|---|---:|---:|---|
| Admin | 3.600 | 2 / 2 | `pengajuans_active_created` |
| Admin, status diajukan | 900 | 2 / 2 | `pengajuans_status_created_at_index` |
| Budi | 1.800 | 2 / 2 | `pengajuans_user_id_created_at_index` |
| Siti, status diajukan | 450 | 2 / 2 | `pengajuans_active_owner_status` |

Sebelum [migrasi indeks](database/migrations/2026_12_22_000000_index_active_pengajuan_lists.php), SQLite memindai seluruh tabel dan membuat B-tree sementara untuk mengurutkan daftar admin. Setelah migrasi, SQLite bisa membaca pengajuan aktif langsung dari indeks sesuai urutan yang diminta. Saat Siti memilih status diajukan, SQLite mencari ID pemilik dan status lewat satu indeks. Kedua indeks baru hanya memuat baris dengan `deleted_at IS NULL`.

Pada keempat skenario ini, jumlah query tetap sama saat ukuran halaman bertambah. Tidak ada pola N+1 pada alur yang diuji. Waktu pencarian masih bergantung pada volume data, offset, dan cache. Hasil pemeriksaan indeks berlaku untuk urutan bawaan di SQLite yang diuji. Jika Anda mengurutkan berdasarkan `tanggal`, SQLite bisa memilih rencana lain.

Untuk menguji kuota login, ID permintaan, jumlah query, dan indeks, jalankan perintah ini dari direktori proyek.

```bash
php artisan test --filter=AuthTest
php artisan test --filter=test_request_id_is_shared
php artisan test --filter=test_list_uses_two_queries
php artisan test --filter=DemoPengajuanTest
```
