<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_users_are_seeded_in_one_query(): void
    {
        $this->expectsDatabaseQueryCount(1);
        $this->seed(UserSeeder::class);
    }

    public function test_demo_seeder_is_repeatable_and_preserves_changed_passwords(): void
    {
        $this->seed();
        $budi = User::where('email', 'budi@instansi.go.id')->firstOrFail();
        $budi->update(['password' => 'new-local-password']);
        $this->seed(UserSeeder::class);
        $this->seed();

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('ruangans', 10);
        $this->assertDatabaseHas('ruangans', ['nama_ruangan' => 'Ruang A', 'kapasitas' => 12]);
        $this->assertDatabaseHas('ruangans', ['nama_ruangan' => 'Ruang B', 'kapasitas' => 24]);
        $this->assertDatabaseCount('pengajuans', 3600);
        $this->assertDatabaseHas('users', ['email' => 'admin@instansi.go.id', 'is_admin' => true]);
        $this->assertSame(1, User::where('is_admin', true)->count());
        $this->assertTrue(Hash::check('new-local-password', $budi->refresh()->password));
    }

    public function test_demo_accounts_are_blocked_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        (new UserSeeder)->run();
    }

    public function test_login_and_logout_revoke_only_the_current_token(): void
    {
        $this->seed(UserSeeder::class);
        $credentials = ['email' => 'siti@instansi.go.id', 'password' => 'password'];
        $other = $this->postJson('/api/login', $credentials)->assertOk()->json('token');
        $token = $this->postJson('/api/login', $credentials)->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')->json('token');
        $this->withToken($token)->getJson('/api/pengajuan')->assertOk();
        $this->postJson('/api/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/pengajuan')->assertUnauthorized();
        $this->withToken($other)->getJson('/api/pengajuan')->assertOk();
        $this->travel(121)->minutes();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/pengajuan')->assertUnauthorized();
    }

    public function test_one_account_reaching_the_limit_does_not_block_others_on_the_same_ip(): void
    {
        User::factory()->create(['email' => 'budi@example.org']);
        User::factory()->create(['email' => 'siti@example.org']);
        $credentials = ['email' => 'budi@example.org', 'password' => 'invalid'];
        $this->postJson('/api/login', ['email' => 'unknown@example.org', 'password' => 'invalid'])
            ->assertUnauthorized()->assertJsonPath('error_code', 'UNAUTHENTICATED');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', $credentials)
                ->assertUnauthorized()->assertJsonPath('error_code', 'UNAUTHENTICATED');
        }
        $this->postJson('/api/login', $credentials)->assertStatus(429)->assertHeader('Retry-After');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/login', ['email' => 'siti@example.org', 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['token']);
    }

    public function test_only_trusted_proxies_can_forward_client_ips(): void
    {
        config(['trustedproxy.proxies' => ['192.0.2.10'], 'auth.login_per_ip' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $first = ['X-Forwarded-For' => '198.51.100.1'];
        $second = ['X-Forwarded-For' => '198.51.100.2'];

        $this->postJson('/api/login', [], $first)->assertUnprocessable();
        $this->postJson('/api/login', [], $second)->assertUnprocessable();
        $this->postJson('/api/login', [], $first)->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20']);
        $this->postJson('/api/login', [], $first)->assertUnprocessable();
        $this->postJson('/api/login', [], $second)->assertStatus(429);
    }

    public function test_account_limit_is_shared_across_client_ips(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$i"])
                ->postJson('/api/login', ['email' => 'budi@example.org'])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->postJson('/api/login', ['email' => 'BUDI@example.org'])->assertStatus(429);
    }

    public function test_shared_ip_still_has_an_aggregate_limit_across_accounts(): void
    {
        config(['auth.login_per_ip' => 2]);
        $this->postJson('/api/login', ['email' => 'budi@example.org'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'siti@example.org'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'admin@example.org'])->assertStatus(429);
    }

    public function test_api_requires_token_and_returns_json_without_accept_header(): void
    {
        $response = $this->get('/api/pengajuan')->assertUnauthorized()->assertHeader('X-Request-ID');
        $response->assertJsonPath('request_id', $response->headers->get('X-Request-ID'));
        $this->get('/api/unknown')->assertNotFound()->assertJsonMissingPath('trace');
    }

    public function test_internal_error_hides_sensitive_details_even_with_debug_enabled(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/test-error', function () {
            throw new \RuntimeException('private database details');
        });

        $this->get('/api/test-error')->assertStatus(500)
            ->assertJsonPath('error_code', 'REQUEST_FAILED')
            ->assertJsonMissingPath('trace')
            ->assertDontSee('private database details');
    }
}
