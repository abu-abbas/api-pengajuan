<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ValidationLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_errors_use_indonesian_field_names(): void
    {
        $this->postJson('/api/login', ['email' => 'budi'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email', ['Alamat email tidak valid.'])
            ->assertJsonPath('errors.password', ['Kata sandi wajib diisi.']);
    }

    public function test_pagination_errors_preserve_the_api_contract_and_show_both_limits(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/pengajuan?per_page=101')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validasi gagal.')
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.per_page', ['Jumlah data per halaman harus antara 1 dan 100.']);

        $this->assertSame($response->headers->get('X-Request-ID'), $response->json('request_id'));

        $this->getJson('/api/pengajuan?per_page=0&page=100001&status=unknown&order=up&sort=name')
            ->assertUnprocessable()
            ->assertJsonPath('errors.per_page.0', 'Jumlah data per halaman harus antara 1 dan 100.')
            ->assertJsonPath('errors.page.0', 'Nomor halaman harus antara 1 dan 100000.')
            ->assertJsonPath('errors.status.0', 'Status pengajuan tidak valid.')
            ->assertJsonPath('errors.order.0', 'Arah pengurutan tidak valid. Pilihan yang tersedia adalah asc, desc.')
            ->assertJsonPath('errors.sort.0', 'Kolom pengurutan tidak valid. Pilihan yang tersedia adalah created_at, tanggal, jam_mulai, status.');
    }

    public function test_submission_errors_translate_dates_times_and_protected_fields(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/pengajuan', [
            'tanggal' => today()->subDay()->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '08:00',
            'ruangan_id' => 999,
            'judul_kegiatan' => str_repeat('a', 256),
            'user_id' => 1,
            'is_admin' => true,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.tanggal.0', 'Tanggal kegiatan harus hari ini atau setelahnya.')
            ->assertJsonPath('errors.jam_selesai.0', 'Jam selesai harus setelah jam mulai.')
            ->assertJsonPath('errors.ruangan_id.0', 'Ruangan yang dipilih tidak ditemukan.')
            ->assertJsonPath('errors.judul_kegiatan.0', 'Judul kegiatan maksimal 255 karakter.')
            ->assertJsonPath('errors.user_id.0', 'Kolom ID pengguna tidak boleh dikirim.')
            ->assertJsonPath('errors.is_admin.0', 'Kolom hak admin tidak boleh dikirim.');
    }

    public function test_invalid_formats_show_the_expected_input(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/pengajuan', [
            'tanggal' => '31-12-2026',
            'jam_mulai' => '25:00',
            'jam_selesai' => '26:00',
            'ruangan_id' => 0,
            'judul_kegiatan' => ['Rapat'],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.tanggal.0', 'Gunakan format YYYY-MM-DD untuk tanggal kegiatan.')
            ->assertJsonPath('errors.jam_mulai.0', 'Gunakan format HH:mm untuk jam mulai.')
            ->assertJsonPath('errors.jam_selesai.0', 'Gunakan format HH:mm untuk jam selesai.')
            ->assertJsonPath('errors.ruangan_id.0', 'ID ruangan minimal 1.')
            ->assertJsonPath('errors.judul_kegiatan.0', 'Judul kegiatan harus berupa teks.');

        $this->getJson('/api/pengajuan?per_page=abc')
            ->assertUnprocessable()
            ->assertJsonPath('errors.per_page.0', 'Jumlah data per halaman harus berupa bilangan bulat.');
    }

    public function test_pagination_labels_are_translated_when_the_fallback_is_indonesian(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/pengajuan')
            ->assertOk()
            ->assertJsonPath('meta.links.0.label', 'Sebelumnya')
            ->assertJsonPath('meta.links.2.label', 'Berikutnya');
    }
}
