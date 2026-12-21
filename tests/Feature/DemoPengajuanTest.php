<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoPengajuanTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_distribution_spans_thirty_six_months_including_leap_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2024-06-15'));
        $this->seed();

        $dates = DB::table('pengajuans')->pluck('tanggal');
        $perMonth = $dates->countBy(fn ($date) => substr($date, 0, 7));
        $this->assertCount(36, $perMonth);
        $this->assertSame([100], $perMonth->unique()->values()->all());
        $this->assertSame('2023-01-01', $dates->min());
        $this->assertSame('2025-12-31', $dates->max());
        foreach (['2023-12-31', '2024-01-01', '2024-02-29', '2024-12-31', '2025-01-01'] as $day) {
            $this->assertContains($day, $dates);
        }

        $perRoom = DB::table('pengajuans')->selectRaw('count(*) as total')->groupBy('ruangan_id')->pluck('total');
        $this->assertSame(array_fill(0, 10, 360), $perRoom->all());

        $totals = DB::table('pengajuans')->join('users', 'user_id', '=', 'users.id')
            ->selectRaw('email, status, count(*) as total')
            ->groupBy('email', 'status')->get()->groupBy('email');
        $this->assertCount(2, $totals);
        foreach (['budi@instansi.go.id', 'siti@instansi.go.id'] as $email) {
            $this->assertEquals([
                'draft' => 450, 'diajukan' => 450, 'disetujui' => 450, 'ditolak' => 450,
            ], $totals[$email]->pluck('total', 'status')->all());
        }
    }

    public function test_reseeding_preserves_edited_and_deleted_records_across_new_year(): void
    {
        $this->travelTo(CarbonImmutable::parse('2025-12-31'));
        $this->seed();
        $ids = DB::table('pengajuans')->orderBy('id')->limit(2)->pluck('id');
        DB::table('pengajuans')->where('id', $ids[0])->update(['judul_kegiatan' => 'Agenda baru']);
        DB::table('pengajuans')->where('id', $ids[1])->update(['deleted_at' => now()]);

        $this->travel(1)->day();
        $this->seed();
        $this->assertDatabaseCount('pengajuans', 3600);
        $this->assertDatabaseHas('pengajuans', ['id' => $ids[0], 'judul_kegiatan' => 'Agenda baru']);
        $this->assertSoftDeleted('pengajuans', ['id' => $ids[1]]);
    }

    public function test_admin_can_page_across_both_year_boundaries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15'));
        $this->seed();
        Sanctum::actingAs(User::where('is_admin', true)->firstOrFail());
        $url = '/api/pengajuan?sort=tanggal&order=asc&per_page=100&page=';

        foreach ([12 => 2025, 24 => 2026] as $page => $year) {
            $this->getJson($url.$page)->assertOk()->assertJsonPath('data.99.tanggal', "$year-12-31");
            $this->getJson($url.($page + 1))->assertOk()->assertJsonPath('data.0.tanggal', ($year + 1).'-01-01');
        }
    }

    public static function listCases(): array
    {
        return [
            'admin' => ['admin', '', 3600, 'pengajuans_active_created'],
            'admin by status' => ['admin', '&status=diajukan', 900, 'pengajuans_status_created_at_index'],
            'owner' => ['budi', '', 1800, 'pengajuans_user_id_created_at_index'],
            'owner by status' => ['siti', '&status=diajukan', 450, 'pengajuans_active_owner_status'],
        ];
    }

    #[DataProvider('listCases')]
    public function test_demo_page_query_count_and_sqlite_plan(string $account, string $filter, int $total, string $index): void
    {
        $this->seed();
        Sanctum::actingAs(User::where('email', $account.'@instansi.go.id')->firstOrFail());

        foreach ([1, 100] as $size) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->getJson("/api/pengajuan?per_page=$size&page=2$filter");
            DB::disableQueryLog();
            $queries = DB::getQueryLog();

            $response->assertOk()->assertJsonCount($size, 'data')
                ->assertJsonPath('meta.current_page', 2)->assertJsonPath('meta.total', $total);
            $this->assertCount(2, $queries);
            $this->assertStringContainsString('count(*)', $queries[0]['query']);

            $plan = DB::select('EXPLAIN QUERY PLAN '.$queries[1]['query'], $queries[1]['bindings']);
            $details = implode("\n", array_column($plan, 'detail'));
            $this->assertStringContainsString($index, $details);
            $this->assertStringNotContainsString('TEMP B-TREE', $details);
        }
    }
}
