<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;

class AuthService
{
    public function login(#[\SensitiveParameter] array $credentials): string
    {
        $guard = Auth::guard('web');

        if (! $guard->once($credentials)) {
            throw new AuthenticationException;
        }

        return $guard->user()->createToken('pengajuan', ['*'], now()->addMinutes(config('sanctum.expiration')))->plainTextToken;
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
