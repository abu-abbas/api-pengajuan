<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ApiContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $id = (string) Str::uuid();
        Log::shareContext(['request_id' => $id]);
        $request->attributes->set('request_id', $id);
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);
        $response->headers->set('X-Request-ID', $id);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->attributes->has('request_id')) {
            return;
        }

        $context = Log::sharedContext();
        unset($context['request_id']);
        Log::withoutContext(['request_id']);
        Log::flushSharedContext();
        Log::shareContext($context);
    }
}
