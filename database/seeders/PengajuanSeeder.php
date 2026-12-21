<?php

namespace Database\Seeders;

use App\Enums\PengajuanStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PengajuanSeeder extends Seeder
{
    private const PREFIX = '[Demo Rapat] ';

    private const TOPICS = [
        'Perencanaan anggaran', 'Evaluasi program', 'Koordinasi tim', 'Tinjauan layanan',
        'Persiapan pelatihan', 'Pembahasan kontrak', 'Rapat teknis', 'Evaluasi risiko',
        'Penyusunan laporan', 'Penutupan bulan',
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Pengajuan demo hanya tersedia di lingkungan lokal dan pengujian.');
        }

        DB::transaction(function () {
            if (DB::table('pengajuans')->where('judul_kegiatan', 'like', self::PREFIX.'%')->exists()) {
                return;
            }

            $users = DB::table('users')->whereIn('email', ['budi@instansi.go.id', 'siti@instansi.go.id'])
                ->orderBy('email')->pluck('id')->all();
            $rooms = DB::table('ruangans')->whereIn('nama_ruangan', array_keys(RuanganSeeder::CAPACITIES))
                ->orderBy('nama_ruangan')->pluck('id')->all();

            if (count($users) !== 2 || count($rooms) !== count(RuanganSeeder::CAPACITIES)) {
                throw new RuntimeException('Jalankan php artisan db:seed untuk menyiapkan akun dan ruangan demo.');
            }

            $today = CarbonImmutable::today();
            $start = $today->startOfYear()->subYear();
            for ($month = 0; $month < 36; $month++) {
                $rows = $this->monthlyRows($start->addMonths($month), $today, $users, $rooms);
                DB::table('pengajuans')->insert($rows);
            }
        });
    }

    private function monthlyRows(CarbonImmutable $month, CarbonImmutable $today, array $users, array $rooms): array
    {
        $rows = [];
        $statuses = PengajuanStatus::cases();
        foreach (self::TOPICS as $slot => $topic) {
            // Rentangkan sepuluh tanggal dari hari pertama hingga hari terakhir bulan.
            $date = $month->addDays(intdiv($slot * ($month->daysInMonth - 1), count(self::TOPICS) - 1));
            $created = $date->subDays(7)->min($today->subDay());

            foreach ($rooms as $index => $roomId) {
                $hour = 8 + ($slot + $index) % 8;
                $timestamp = $created->setTime($hour, $index);
                $status = $statuses[(count($rows) + $month->month) % count($statuses)];
                $rows[] = [
                    'user_id' => $users[($slot + $index) % 2],
                    'ruangan_id' => $roomId,
                    'judul_kegiatan' => self::PREFIX.$topic.' - '.$date->format('Y-m-d'),
                    'tanggal' => $date->toDateString(),
                    'jam_mulai' => sprintf('%02d:00', $hour),
                    'jam_selesai' => sprintf('%02d:00', $hour + 1),
                    'status' => $status->value,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        return $rows;
    }
}
