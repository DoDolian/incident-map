<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddDeprecationHeaders
{
    public function handle(Request $request, Closure $next, string $successorPath = ''): Response
    {
        $response = $next($request);

        if ($successorPath === '') {
            return $response;
        }

        $url = $successorPath;

        foreach ($request->route()?->parameters() ?? [] as $key => $value) {
            $url = str_replace('{'.$key.'}', (string) $value, $url);
        }

        $response->headers->set('Deprecation', 'true');
        $response->headers->set('Link', '<'.$url.'>; rel="successor-version"');
        $response->headers->set('Sunset', now()->addMonths(3)->toRfc7231String());

        return $response;
    }
}
