<?php

namespace App\Models;

use App\Enums\PengajuanStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['ruangan_id', 'judul_kegiatan', 'tanggal', 'jam_mulai', 'jam_selesai'])]
class Pengajuan extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['status' => PengajuanStatus::class];
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->is_admin ? $query : $query->where('user_id', $user->id);
    }
}
