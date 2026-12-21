<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RuanganSeeder extends Seeder
{
    public const CAPACITIES = [
        'Ruang A' => 12,
        'Ruang B' => 24,
        'Ruang C' => 8,
        'Ruang D' => 16,
        'Ruang E' => 20,
        'Ruang F' => 30,
        'Ruang G' => 36,
        'Ruang H' => 48,
        'Ruang I' => 60,
        'Ruang J' => 80,
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Ruangan demo hanya tersedia di lingkungan lokal dan pengujian.');
        }

        $rooms = [];
        foreach (self::CAPACITIES as $name => $capacity) {
            $rooms[] = ['nama_ruangan' => $name, 'kapasitas' => $capacity];
        }

        DB::table('ruangans')->insertOrIgnore($rooms);
    }
}
