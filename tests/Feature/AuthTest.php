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
        $this->assertDatabaseCount('ruangans', 2);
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

    public function test_invalid_credentials_have_generic_errors_and_rate_limit(): void
    {
        User::factory()->create(['email' => 'budi@example.org']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => $i === 0 ? 'budi@example.org' : 'unknown@example.org',
                'password' => 'invalid',
            ])->assertUnauthorized()->assertJsonPath('error_code', 'UNAUTHENTICATED');
        }
        $this->postJson('/api/login')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertDatabaseCount('personal_access_tokens', 0);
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
