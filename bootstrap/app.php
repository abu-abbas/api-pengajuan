<?php

use App\Exceptions\ApiErrors;
use App\Http\Middleware\ApiContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ApiContext::class);
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // ApiErrors mencatat konteks yang aman tanpa isi permintaan atau SQL.
        $exceptions->report(fn (Throwable $exception) => ! request()->is('api/*'));
        $exceptions->render(ApiErrors::render(...));
    })->create();
