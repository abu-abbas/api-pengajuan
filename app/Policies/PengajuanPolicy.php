<?php

namespace App\Policies;

use App\Models\Pengajuan;
use App\Models\User;

class PengajuanPolicy
{
    public function view(User $user, Pengajuan $pengajuan): bool
    {
        return $user->is_admin || $pengajuan->user_id === $user->id;
    }

    public function update(User $user, Pengajuan $pengajuan): bool
    {
        return $this->view($user, $pengajuan);
    }

    public function delete(User $user, Pengajuan $pengajuan): bool
    {
        return $this->view($user, $pengajuan);
    }
}
