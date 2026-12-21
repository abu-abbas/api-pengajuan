<?php

namespace Tests\Unit;

use App\Enums\PengajuanStatus as Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PengajuanStatusTest extends TestCase
{
    public static function transitions(): array
    {
        return [
            'submit' => [Status::Draft, Status::Diajukan, false, true],
            'withdraw' => [Status::Diajukan, Status::Draft, false, true],
            'skip submission' => [Status::Draft, Status::Disetujui, true, false],
            'self approval' => [Status::Diajukan, Status::Disetujui, false, false],
            'self rejection' => [Status::Diajukan, Status::Ditolak, false, false],
            'approve' => [Status::Diajukan, Status::Disetujui, true, true],
            'reject' => [Status::Diajukan, Status::Ditolak, true, true],
            'reopen approved' => [Status::Disetujui, Status::Draft, false, false],
            'reverse rejection' => [Status::Ditolak, Status::Disetujui, true, false],
        ];
    }

    #[DataProvider('transitions')]
    public function test_status_transition(Status $from, Status $to, bool $admin, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canChangeTo($to, $admin));
    }
}
