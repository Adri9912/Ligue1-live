<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RedirectToCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('seo.canonical_host_redirect') !== true
            || ! ($request->isMethod('GET') || $request->isMethod('HEAD'))
            || $request->is('up', 'api', 'api/*')) {
            return $next($request);
        }

        $parts = parse_url(rtrim((string) config('app.url'), '/'));
        $scheme = strtolower($parts['scheme'] ?? '');
        $targetHost = strtolower($parts['host'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || $targetHost === '') {
            return $next($request);
        }

        // Le proxy peut terminer TLS. Seuls l’hôte et un éventuel port explicite comptent.
        if (strtolower($request->getHost()) === $targetHost
            && (! isset($parts['port']) || (int) $request->getPort() === (int) $parts['port'])) {
            return $next($request);
        }

        $canonicalBase = $scheme.'://'.$targetHost.(isset($parts['port']) ? ':'.$parts['port'] : '');
        $uri = $request->getRequestUri();
        abort_if(preg_match('/[\x00-\x1F\x7F]/', $uri) === 1, 400);
        $destination = $canonicalBase.'/'.ltrim($uri, '/\\');

        return response('', 301, ['Location' => $destination, 'Cache-Control' => 'public, max-age=3600']);
    }
}
