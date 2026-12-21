# Analisis tugas 3 dan 4

## Tugas 3 — Validasi dan penanganan kesalahan

FormRequest memisahkan parameter pencarian dari isi permintaan. Login dan penulisan pengajuan hanya membaca body. Daftar pengajuan hanya membaca query string. Controller meneruskan hasil `validated()` ke service. Pada PUT, policy memeriksa pemilik sebelum validasi data.

Validasi format memeriksa tanggal, rentang waktu dan ID ruangan. Service memeriksa perubahan status berdasarkan status terakhir dan peran pengguna. Pemeriksaan ini berjalan di dalam transaksi saat memperbarui data. Jika validasi gagal, transaksi dibatalkan.

Handler global di `bootstrap/app.php` meneruskan exception API ke `ApiErrors`. Berikut contoh respons HTTP 422 saat jam selesai mendahului jam mulai.

```json
{
  "message": "Validasi gagal.",
  "error_code": "VALIDATION_ERROR",
  "request_id": "eb64f69e-ad3a-4f28-b28f-93ef597fd973",
  "errors": {
    "jam_selesai": ["The jam selesai field must be a date after jam mulai."]
  }
}
```

| HTTP | Kode | Tindakan klien |
|---|---|---|
| 401 | UNAUTHENTICATED | Periksa kredensial atau login kembali. |
| 403 | FORBIDDEN | Gunakan pengajuan yang dapat diakses. |
| 404 | NOT_FOUND | Periksa ID dan endpoint. |
| 405 | METHOD_NOT_ALLOWED | Periksa metode HTTP. |
| 413 | PAYLOAD_TOO_LARGE | Kurangi ukuran permintaan. |
| 422 | VALIDATION_ERROR | Perbaiki kolom dalam `errors`. |
| 429 | RATE_LIMITED | Tunggu sesuai header `Retry-After`. |
| 500 | REQUEST_FAILED | Gunakan ID permintaan untuk menelusuri log. |

Cari nilai header `X-Request-ID` dalam `storage/logs/laravel.log`. Log mencatat `request_id`, `user_id`, pola endpoint, metode, status HTTP, kelas exception dan `error_code`. Nilai `user_id` dapat kosong sebelum autentikasi. Handler menghindari pencatatan body, token, kata sandi, dan pesan SQL mentah.

## Tugas 4 — Pagination, filtering dan sorting

Contoh permintaan pengguna yang sudah login

```http
GET /api/pengajuan?status=diajukan&sort=created_at&order=desc&page=1&per_page=10
```

1. Scope `visibleTo` membatasi query ke data pemilik. Admin dapat melihat seluruh pengajuan aktif.
2. Eloquent mengecualikan data yang sudah dihapus secara logis.
3. Service menambahkan filter status sebelum menghitung jumlah data. Nilai `meta.total` mengikuti batas hak akses.
4. FormRequest membatasi nama kolom dan arah urutan. Parameter SQL mengikat nilai filter. Daftar kolom yang diizinkan melindungi nama kolom dinamis.
5. Service mengurutkan ID secara menurun jika nilai urutan utama sama. Ini menjaga hasil tetap konsisten untuk kumpulan data yang sama.
6. Paginator menghasilkan `data`, `links` dan `meta`. Tautan halaman membawa parameter yang sudah divalidasi.

Pagination berbasis offset mendukung nomor halaman dan jumlah total. Halaman yang jauh dapat membutuhkan pemindaian lebih banyak baris. Batas 100 data per halaman menjaga ukuran respons. Indeks gabungan mendukung pencarian berdasarkan pemilik atau status dan waktu pembuatan.
