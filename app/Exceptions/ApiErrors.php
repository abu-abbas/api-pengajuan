<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiErrors
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        $status = match (true) {
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };

        [$code, $message] = match ($status) {
            401 => ['UNAUTHENTICATED', 'Autentikasi gagal.'],
            403 => ['FORBIDDEN', 'Akses ditolak.'],
            404 => ['NOT_FOUND', 'Data atau endpoint tidak ditemukan.'],
            405 => ['METHOD_NOT_ALLOWED', 'Metode HTTP tidak diizinkan.'],
            413 => ['PAYLOAD_TOO_LARGE', 'Permintaan terlalu besar.'],
            422 => ['VALIDATION_ERROR', 'Validasi gagal.'],
            429 => ['RATE_LIMITED', 'Terlalu banyak permintaan.'],
            default => ['REQUEST_FAILED', 'Permintaan gagal diproses.'],
        };

        $id = $request->attributes->get('request_id');
        Log::log($status >= 500 ? 'error' : 'warning', 'api.error', [
            'request_id' => $id,
            'user_id' => $request->user()?->id,
            'endpoint' => $request->route()?->uri() ?? 'unmatched',
            'method' => $request->method(),
            'error_code' => $code,
            'status' => $status,
            'exception' => $exception::class,
        ]);

        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        if ($status === 401) {
            $headers['WWW-Authenticate'] = 'Bearer';
        }

        return response()->json([
            'message' => $message,
            'error_code' => $code,
            'request_id' => $id,
            'errors' => $exception instanceof ValidationException ? $exception->errors() : (object) [],
        ], $status, $headers);
    }
}
