<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PengajuanController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('pengajuan', [PengajuanController::class, 'index']);
    Route::post('pengajuan', [PengajuanController::class, 'store']);
    Route::get('pengajuan/{pengajuan}', [PengajuanController::class, 'show'])->whereNumber('pengajuan');
    Route::put('pengajuan/{pengajuan}', [PengajuanController::class, 'update'])->whereNumber('pengajuan');
    Route::delete('pengajuan/{pengajuan}', [PengajuanController::class, 'destroy'])->whereNumber('pengajuan');
});
