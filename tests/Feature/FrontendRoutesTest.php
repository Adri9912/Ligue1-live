<?php
namespace Tests\Feature;
use Tests\TestCase;
class FrontendRoutesTest extends TestCase
{
    public function test_spa_routes_assets_and_private_files_are_served_safely(): void
    {
        $directory=base_path('dist');$made=!is_file($directory.'/index.html');
        if(!is_dir($directory.'/assets'))mkdir($directory.'/assets',0775,true);
        $file='test-'.bin2hex(random_bytes(6)).'.js';file_put_contents($directory.'/assets/'.$file,'export const value=1;');
        if($made)file_put_contents($directory.'/index.html','<!doctype html><div id="app"></div>');
        try {
            $page=$this->get('/mon-equipe')->assertOk()->assertHeader('Cache-Control','no-cache, public')->assertHeader('X-Content-Type-Options','nosniff');
            $this->assertSame([], $page->headers->getCookies());
            $page->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
                ->assertHeader('Content-Type','text/html; charset=utf-8')
                ->assertSee('<div id="app">',false)
                ->assertSee('<title>Mon équipe · Ligue 1 Live</title>',false)
                ->assertSee('<meta name="description"',false)
                ->assertSee('<meta name="robots" content="noindex, follow">',false)
                ->assertDontSee('rel="canonical"',false);
            $response=$this->get('/assets/'.$file)->assertOk();
            $this->assertSame([],$response->headers->getCookies(),'Les assets publics ne doivent pas émettre de cookies de session');
            $this->assertStringContainsString('text/javascript',$response->headers->get('Content-Type'));
            $this->assertStringContainsString('immutable',$response->headers->get('Cache-Control'));
            foreach(['/.env','/composer.json','/storage/logs/laravel.log','/assets/../../.env','/api/unknown'] as $path) {
                $response=$this->get($path);
                $this->assertContains($response->status(),[403,404],$path.' doit rester inaccessible');
            }
        } finally { unlink($directory.'/assets/'.$file);if($made)unlink($directory.'/index.html'); }
    }

    public function test_account_session_still_provides_csrf_and_session_cookies(): void
    {
        config(['accounts.enabled' => true]);
        $response = $this->getJson('/api/account/session')->assertOk()
            ->assertCookie(config('session.cookie'))
            ->assertCookie('XSRF-TOKEN');
        $this->assertNotEmpty($response->json('csrfToken'));
    }

    public function test_football_json_responses_have_security_headers(): void
    {
        config(['football.api_football_key' => '', 'football.highlightly_key' => '']);
        foreach (['/api/status', '/api/matches', '/api/overview', '/api/bootstrap', '/api/matches/9001'] as $path) {
            $response = $this->getJson($path)->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            if ($path === '/api/bootstrap') {
                $response->assertJsonStructure(['mode', 'source', 'season', 'fixtures' => ['matches', 'fetchedAt', 'stale'], 'overview' => ['teams', 'standings', 'fetchedAt', 'stale']]);
            }
        }
    }
}
