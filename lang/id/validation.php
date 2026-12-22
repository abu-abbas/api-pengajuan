<?php

return [
    'after' => ':Attribute harus setelah :date.',
    'after_or_equal' => ':Attribute harus :date atau setelahnya.',
    'between' => [
        'numeric' => ':Attribute harus antara :min dan :max.',
    ],
    'date_format' => 'Gunakan format :format untuk :attribute.',
    'email' => ':Attribute tidak valid.',
    'enum' => ':Attribute tidak valid.',
    'exists' => ':Attribute tidak ditemukan.',
    'in' => ':Attribute tidak valid. Pilihan yang tersedia adalah :values.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'max' => [
        'string' => ':Attribute maksimal :max karakter.',
    ],
    'min' => [
        'numeric' => ':Attribute minimal :min.',
    ],
    'missing' => 'Kolom :attribute tidak boleh dikirim.',
    'required' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'uploaded' => 'Berkas untuk :attribute gagal diunggah.',

    'custom' => [
        'ruangan_id' => ['exists' => 'Ruangan yang dipilih tidak ditemukan.'],
        'tanggal' => ['date_format' => 'Gunakan format YYYY-MM-DD untuk :attribute.'],
        'jam_mulai' => ['date_format' => 'Gunakan format HH:mm untuk :attribute.'],
        'jam_selesai' => ['date_format' => 'Gunakan format HH:mm untuk :attribute.'],
    ],

    'attributes' => [
        'email' => 'alamat email',
        'password' => 'kata sandi',
        'user_id' => 'ID pengguna',
        'is_admin' => 'hak admin',
        'ruangan_id' => 'ID ruangan',
        'judul_kegiatan' => 'judul kegiatan',
        'tanggal' => 'tanggal kegiatan',
        'jam_mulai' => 'jam mulai',
        'jam_selesai' => 'jam selesai',
        'status' => 'status pengajuan',
        'sort' => 'kolom pengurutan',
        'order' => 'arah pengurutan',
        'page' => 'nomor halaman',
        'per_page' => 'jumlah data per halaman',
    ],

    'values' => [
        'tanggal' => ['today' => 'hari ini'],
    ],
];
