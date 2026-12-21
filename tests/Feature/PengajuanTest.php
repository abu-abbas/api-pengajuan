<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\User;
use Database\Seeders\RuanganSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PengajuanTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserSeeder::class, RuanganSeeder::class]);
        $this->owner = User::where('email', 'budi@instansi.go.id')->firstOrFail();
        $this->other = User::where('email', 'siti@instansi.go.id')->firstOrFail();
        $this->admin = User::where('is_admin', true)->firstOrFail();
        Sanctum::actingAs($this->owner);
    }

    private function payload(): array
    {
        return [
            'judul_kegiatan' => 'Rapat bulanan',
            'ruangan_id' => 1,
            'tanggal' => today()->addDay()->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '10:00',
        ];
    }

    private function createPengajuan(string $status = 'draft'): int
    {
        return $this->postJson('/api/pengajuan', $this->payload() + ['status' => $status])
            ->assertCreated()->assertJsonPath('data.user_id', $this->owner->id)->json('data.id');
    }

    public function test_owner_can_create_read_edit_and_soft_delete(): void
    {
        $id = $this->postJson('/api/pengajuan', $this->payload())->assertCreated()
            ->assertJsonPath('data.status', 'draft')->json('data.id');
        $url = "/api/pengajuan/$id";
        $this->getJson($url)->assertOk()->assertJsonPath('data.user_id', $this->owner->id);
        $this->putJson($url, ['judul_kegiatan' => 'Evaluasi', 'status' => 'diajukan'] + $this->payload())
            ->assertOk()->assertJsonPath('data.judul_kegiatan', 'Evaluasi')->assertJsonPath('data.status', 'diajukan');
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted('pengajuans', ['id' => $id]);
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/pengajuan')->assertJsonCount(0, 'data');
    }

    public function test_other_user_has_no_access_to_owner_records(): void
    {
        $url = '/api/pengajuan/'.$this->createPengajuan();
        Sanctum::actingAs($this->other);
        $this->getJson('/api/pengajuan')->assertJsonCount(0, 'data');
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, $this->payload())->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->assertSame(1, Pengajuan::count());
    }

    public function test_only_admin_can_decide_and_final_status_locks_edits(): void
    {
        $url = '/api/pengajuan/'.$this->createPengajuan('diajukan');
        $approval = $this->payload() + ['status' => 'disetujui'];
        $this->putJson($url, $approval)->assertUnprocessable()->assertJsonValidationErrors('status');
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/pengajuan')->assertJsonCount(1, 'data');
        $this->getJson($url)->assertOk();
        $this->putJson($url, $approval)->assertOk()->assertJsonPath('data.status', 'disetujui');
        Sanctum::actingAs($this->owner);
        $this->putJson($url, $this->payload())->assertUnprocessable();
        Sanctum::actingAs($this->admin);
        $this->deleteJson($url)->assertNoContent();
    }

    public function test_invalid_fields_and_privileged_properties_are_rejected(): void
    {
        $this->postJson('/api/pengajuan', [
            'user_id' => $this->other->id,
            'is_admin' => true,
            'ruangan_id' => 999,
            'tanggal' => today()->subDay()->toDateString(),
            'jam_selesai' => '08:30',
        ] + $this->payload())->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'is_admin', 'ruangan_id', 'tanggal', 'jam_selesai']);
        $this->postJson('/api/pengajuan', $this->payload() + ['status' => 'disetujui'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertDatabaseCount('pengajuans', 0);
    }

    public static function listPages(): array
    {
        return [
            'owner, one record' => [false, 1],
            'owner, full page' => [false, 100],
            'admin, one record' => [true, 1],
            'admin, full page' => [true, 100],
        ];
    }

    #[DataProvider('listPages')]
    public function test_list_uses_two_queries_regardless_of_page_size(bool $asAdmin, int $pageSize): void
    {
        $row = $this->payload() + ['status' => 'diajukan'];
        Pengajuan::query()->insert([
            ...array_fill(0, 100, $row + ['user_id' => $this->owner->id]),
            $row + ['user_id' => $this->other->id],
        ]);

        if ($asAdmin) {
            Sanctum::actingAs($this->admin);
        }

        $this->expectsDatabaseQueryCount(2);
        $this->getJson("/api/pengajuan?status=diajukan&per_page=$pageSize")
            ->assertOk()
            ->assertJsonCount($pageSize, 'data')
            ->assertJsonPath('meta.total', $asAdmin ? 101 : 100);
    }

    public function test_filter_pagination_sort_and_limits(): void
    {
        $this->createPengajuan();
        $first = $this->createPengajuan('diajukan');
        $this->travel(1)->second();
        $last = $this->createPengajuan('diajukan');
        $this->getJson('/api/pengajuan?status=diajukan&sort=created_at&order=desc&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $last);
        $this->getJson('/api/pengajuan?status=diajukan&sort=created_at&order=asc&per_page=1')
            ->assertOk()->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/pengajuan?status=diajukan&per_page=1&page=2')
            ->assertOk()->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/pengajuan?sort=password&order=invalid&per_page=101&page=0&status=unknown')
            ->assertUnprocessable()->assertJsonValidationErrors(['sort', 'order', 'per_page', 'page', 'status']);
    }

    public function test_request_id_is_shared_across_channels_and_isolated_between_requests(): void
    {
        $records = [];
        Log::shareContext(['component' => 'pengajuan']);
        Log::listen(function (MessageLogged $event) use (&$records) {
            $records[$event->message] = $event->context;
        });
        Route::get('/api/log-test', function () {
            Log::info('start');
            Log::channel('single')->debug('detail');

            return response()->noContent();
        });

        $success = $this->getJson('/api/log-test', ['X-Request-ID' => 'client-id'])->assertNoContent();
        $id = $success->headers->get('X-Request-ID');
        $this->assertNotEmpty($id);
        $this->assertNotSame('client-id', $id);
        $this->assertSame($id, $records['start']['request_id']);
        $this->assertSame($id, $records['detail']['request_id']);

        $response = $this->postJson('/api/pengajuan', ['judul_kegiatan' => 'private'])
            ->assertUnprocessable()->assertJsonPath('error_code', 'VALIDATION_ERROR');
        $context = $records['api.error'];
        $this->assertNotSame($id, $context['request_id']);
        $this->assertSame($response->headers->get('X-Request-ID'), $context['request_id']);
        $this->assertSame($response->json('request_id'), $context['request_id']);
        $this->assertSame($this->owner->id, $context['user_id']);
        $this->assertSame('api/pengajuan', $context['endpoint']);
        $this->assertSame('VALIDATION_ERROR', $context['error_code']);
        $this->assertStringNotContainsString('private', json_encode($context));

        Log::info('outside');
        $this->assertArrayNotHasKey('request_id', $records['outside']);
        $this->assertSame('pengajuan', $records['outside']['component']);
        $this->assertArrayNotHasKey('request_id', Log::sharedContext());
    }
}
