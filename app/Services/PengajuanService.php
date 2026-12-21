<?php

namespace App\Services;

use App\Enums\PengajuanStatus;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PengajuanService
{
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        return Pengajuan::query()
            ->visibleTo($user)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy($filters['sort'] ?? 'created_at', $filters['order'] ?? 'desc')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10, page: $filters['page'] ?? 1)
            ->appends($filters);
    }

    public function create(User $user, array $data): Pengajuan
    {
        $pengajuan = new Pengajuan;
        $pengajuan->user_id = $user->id;
        $pengajuan->status = PengajuanStatus::Draft;

        return $this->save($pengajuan, $user, $data);
    }

    public function update(Pengajuan $pengajuan, User $user, array $data): Pengajuan
    {
        // Baca ulang status setelah SQLite memperoleh kunci tulis.
        return DB::transaction(function () use ($pengajuan, $user, $data) {
            $current = Pengajuan::query()->findOrFail($pengajuan->id);

            return $this->save($current, $user, $data);
        });
    }

    private function save(Pengajuan $pengajuan, User $user, array $data): Pengajuan
    {
        $target = isset($data['status']) ? PengajuanStatus::from($data['status']) : $pengajuan->status;

        if (! $pengajuan->status->canChangeTo($target, $user->is_admin)) {
            throw ValidationException::withMessages(['status' => 'Perubahan status tidak diizinkan.']);
        }

        unset($data['status']);
        $pengajuan->fill($data);
        $pengajuan->status = $target;
        $pengajuan->save();

        return $pengajuan->refresh();
    }

    public function delete(Pengajuan $pengajuan): void
    {
        $pengajuan->delete();
    }
}
