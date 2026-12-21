<?php

namespace App\Enums;

enum PengajuanStatus: string
{
    case Draft = 'draft';
    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function isFinal(): bool
    {
        return in_array($this, [self::Disetujui, self::Ditolak], true);
    }

    public function canChangeTo(self $target, bool $isAdmin): bool
    {
        if ($target->isFinal()) {
            return $isAdmin && $this === self::Diajukan;
        }

        return ! $this->isFinal();
    }
}
