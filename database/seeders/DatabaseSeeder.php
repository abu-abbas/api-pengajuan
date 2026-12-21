<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);

        DB::table('ruangans')->insertOrIgnore([
            ['nama_ruangan' => 'Ruang A', 'kapasitas' => 12],
            ['nama_ruangan' => 'Ruang B', 'kapasitas' => 24],
        ]);
    }
}
