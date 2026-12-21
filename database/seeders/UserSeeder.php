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

        foreach (['admin', 'budi', 'siti'] as $name) {
            User::firstOrCreate(
                ['email' => $name.'@instansi.go.id'],
                ['name' => ucfirst($name), 'password' => 'password', 'is_admin' => $name === 'admin']
            );
        }
    }
}
