<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX pengajuans_active_created ON pengajuans (created_at, id) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX pengajuans_active_owner_status ON pengajuans (user_id, status, created_at, id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX pengajuans_active_owner_status');
        DB::statement('DROP INDEX pengajuans_active_created');
    }
};
