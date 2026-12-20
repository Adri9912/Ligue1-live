<?php
use App\Football\League;
use App\Football\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
require __DIR__.'/accounts.php';
Route::get('/assets/{file}', function (string $file) {
    $extension=pathinfo($file,PATHINFO_EXTENSION);
    $types=['js'=>'text/javascript','css'=>'text/css','woff2'=>'font/woff2','png'=>'image/png','svg'=>'image/svg+xml'];
    abort_unless(isset($types[$extension]),404);
    $path=base_path('dist/assets/'.$file);abort_unless(is_file($path),404);
    return response()->file($path,['Content-Type'=>$types[$extension],'Cache-Control'=>'public, max-age=31536000, immutable','X-Content-Type-Options'=>'nosniff']);
})->where('file','[A-Za-z0-9_-]+\.[A-Za-z0-9]+')->withoutMiddleware('web');
Route::get('/robots.txt', function (Request $request) {
    return response(Seo::robotsTxt(Seo::baseUrl($request)), 200, [
        'Content-Type' => 'text/plain; charset=utf-8',
        'Cache-Control' => 'public, max-age=3600',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->withoutMiddleware('web');
Route::get('/llms.txt', function (Request $request, League $league) {
    return response(Seo::llmsTxt(Seo::baseUrl($request), $league->cachedCatalog()), 200, [
        'Content-Type' => 'text/plain; charset=utf-8',
        'Cache-Control' => 'public, max-age=3600',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->withoutMiddleware('web');
Route::get('/sitemap.xml', function (Request $request, League $league) {
    return response(Seo::sitemapXml(Seo::baseUrl($request), $league->cachedCatalog()), 200, [
        'Content-Type' => 'application/xml; charset=utf-8',
        'Cache-Control' => 'public, max-age=1800',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->withoutMiddleware('web');
Route::get('/equipes/{slug}', function (League $league, string $slug) {
    $team = Seo::resolveClub($slug, $league->cachedCatalog()['teams']);
    return redirect($team ? Seo::clubPath($team) : '/clubs/'.strtolower($slug), 301);
})->where('slug', '[A-Za-z0-9-]+')->withoutMiddleware('web');

Route::fallback(function (Request $request, League $league) {
    abort_if($request->is('api','api/*') || str_contains($request->path(),'.'),404);
    if ($target = Seo::lowercaseRedirect($request, $league)) {
        return redirect($target, 301);
    }
    $index=base_path('dist/index.html');abort_unless(is_file($index),503,'Compilez l’interface avec npm run build.');
    $meta = Seo::resolve($request, $league);
    $html = Seo::inject(file_get_contents($index), $meta, Seo::baseUrl($request));
    $headers = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => $meta['status'] === 503 ? 'no-store' : 'no-cache, public',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' https://media.api-sports.io https://highlightly.net https://r2.thesportsdb.com https://www.thesportsdb.com data:; connect-src 'self'; base-uri 'self'; frame-ancestors 'none'",
    ];
    if ($request->isSecure()) {
        $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
    }
    if ($meta['status'] === 503) {
        $headers['Retry-After'] = '60';
    }
    return response($html, $meta['status'], $headers);
})->withoutMiddleware('web');
