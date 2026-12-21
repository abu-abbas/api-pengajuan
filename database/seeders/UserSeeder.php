<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Akun demo hanya tersedia di lingkungan lokal dan pengujian.');
        }

        User::query()->fillAndInsertOrIgnore([
            ['name' => 'Admin', 'email' => 'admin@instansi.go.id', 'password' => 'password', 'is_admin' => true],
            ['name' => 'Budi', 'email' => 'budi@instansi.go.id', 'password' => 'password', 'is_admin' => false],
            ['name' => 'Siti', 'email' => 'siti@instansi.go.id', 'password' => 'password', 'is_admin' => false],
        ]);
    }
}
