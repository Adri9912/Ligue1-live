<?php

namespace Tests\Feature;

use App\Football\League;
use App\Football\Seo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SeoTest extends TestCase
{
    private const BASE = 'https://ligue1.test';
    private const CLUB = '/clubs/olympique-de-marseille-81';
    private const MATCH = '/matchs/olympique-de-marseille-paris-saint-germain-9001';
    private const PAGES = [
        '/actualites', '/classement', '/classement/attaques', '/classement/defenses', '/classement/buteurs',
        '/classement/passeurs', '/clubs', '/statistiques', '/retro', '/a-propos', '/contact',
    ];
    private const PRIVATE_PAGES = [
        '/connexion', '/inscription', '/mon-compte', '/administration',
        '/mot-de-passe/oublie', '/mot-de-passe/reinitialiser',
    ];
    private bool $made = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => self::BASE.'/', 'football.season' => 2026, 'football.provider' => 'api-football',
            'football.api_football_key' => '', 'football.highlightly_key' => '', 'football.refresh_mode' => 'auto',
            'seo.canonical_host_redirect' => false, 'seo.google_site_verification' => '', 'trustedproxy.proxies' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake([]);
        $index = base_path('dist/index.html');
        $this->made = !is_file($index);
        if ($this->made) {
            if (!is_dir(dirname($index))) mkdir(dirname($index), 0775, true);
            file_put_contents($index, '<!doctype html><head><title>Ancien titre</title><meta name="description" content="Ancien texte"></head><div id="app"></div>');
        }
    }

    protected function tearDown(): void
    {
        try {
            Http::assertNothingSent();
        } finally {
            if ($this->made) unlink(base_path('dist/index.html'));
            parent::tearDown();
        }
    }

    private function schemas(string $html): array
    {
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $parts));
        $nodes = json_decode($parts[1], true, 512, JSON_THROW_ON_ERROR);
        return array_column($nodes, null, '@type');
    }

    public function test_spa_pages_are_cookie_free_and_only_send_hsts_over_https(): void
    {
        foreach (['/', '/classement', '/mon-equipe', self::CLUB, self::MATCH] as $path) {
            $response = $this->get('http://ligue1.test'.$path)->assertOk()
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
                ->assertHeaderMissing('Strict-Transport-Security');
            $this->assertSame([], $response->headers->getCookies(), $path);
        }

        $hsts = 'max-age=31536000; includeSubDomains';
        $this->get(self::BASE.'/')->assertOk()->assertHeader('Strict-Transport-Security', $hsts);
        // Sans proxy de confiance configuré, X-Forwarded-Proto ne doit pas déclencher HSTS sur HTTP simple.
        $this->get('http://ligue1.test/classement', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()->assertHeaderMissing('Strict-Transport-Security');
        $this->get('http://ligue1.test/', ['X-Forwarded-Proto' => 'http'])
            ->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_google_site_verification_is_escaped_and_omitted_when_blank(): void
    {
        config(['seo.google_site_verification' => '  token"><script>&  ']);
        $this->get('/')->assertOk()
            ->assertSee('<meta name="google-site-verification" content="token&quot;&gt;&lt;script&gt;&amp;">', false)
            ->assertDontSee('token"><script>', false);

        foreach (['', " \t "] as $blank) {
            config(['seo.google_site_verification' => $blank]);
            $this->get('/')->assertOk()->assertDontSee('google-site-verification');
        }
    }

    public function test_canonical_host_redirect_can_be_disabled(): void
    {
        config(['seo.canonical_host_redirect' => false]);
        $this->get('https://www.ligue1.test/classement')->assertOk()->assertHeaderMissing('Location');
    }

    public function test_canonical_host_redirects_preserve_the_uri_without_setting_cookies(): void
    {
        config(['seo.canonical_host_redirect' => true]);
        foreach ([
            'https://ligue1-live.alwaysdata.net/' => '/',
            'https://ligue1-live.alwaysdata.net/classement?a=1&a=2&q=OM%20PSG' => '/classement?a=1&a=2&q=OM%20PSG',
            'https://www.ligue1.test/robots.txt' => '/robots.txt',
            'https://www.ligue1.test/sitemap.xml' => '/sitemap.xml',
            'https://www.ligue1.test/connexion' => '/connexion',
            // La route de désinscription utilise le groupe web, contrairement au fallback de la SPA.
            'https://www.ligue1.test/emails/rappels/1/desactiver' => '/emails/rappels/1/desactiver',
            'https://www.ligue1.test//evil.test/foo' => '/evil.test/foo',
        ] as $url => $path) {
            $response = $this->get($url)->assertStatus(301)
                ->assertHeader('Location', self::BASE.$path)
                ->assertHeader('Cache-Control', 'max-age=3600, public');
            $this->assertSame([], $response->headers->getCookies(), $url);
        }

        $head = $this->head('https://www.ligue1.test/classement?tri=dom')->assertStatus(301)
            ->assertHeader('Location', self::BASE.'/classement?tri=dom');
        $this->assertSame([], $head->headers->getCookies(), 'HEAD');

        // Requête serveur brute contenant antislashs ou caractères de contrôle rejetée ou normalisée.
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        $backslashRequest = new \Illuminate\Http\Request(server: [
            'HTTP_HOST' => 'www.ligue1.test', 'HTTPS' => 'on', 'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/\\evil.test/foo?a=1&a=2',
        ]);
        $backslashResponse = $kernel->handle($backslashRequest);
        $this->assertSame(301, $backslashResponse->getStatusCode());
        $this->assertSame(self::BASE.'/evil.test/foo?a=1&a=2', $backslashResponse->headers->get('Location'));
        $this->assertSame([], $backslashResponse->headers->getCookies());

        $controlRequest = new \Illuminate\Http\Request(server: [
            'HTTP_HOST' => 'www.ligue1.test', 'HTTPS' => 'on', 'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => "/classement\r\nX-Test: 1",
        ]);
        $this->assertSame(400, $kernel->handle($controlRequest)->getStatusCode());
    }

    public function test_canonical_host_redirect_skips_matching_hosts_health_api_and_post(): void
    {
        config(['seo.canonical_host_redirect' => true]);
        $this->get(self::BASE.'/')->assertOk();
        $this->get('https://LIGUE1.TEST/classement')->assertOk();
        $this->get('http://ligue1.test/classement')->assertOk();

        $alias = 'https://ligue1-live.alwaysdata.net';
        $this->get($alias.'/up')->assertOk();
        $this->get($alias.'/api')->assertNotFound();
        $this->getJson($alias.'/api/status')->assertOk();
        $this->post($alias.'/classement')->assertStatus(405)->assertHeaderMissing('Location');
    }

    public function test_canonical_host_redirect_uses_the_host_from_a_trusted_proxy(): void
    {
        config(['seo.canonical_host_redirect' => true, 'trustedproxy.proxies' => ['127.0.0.1']]);
        $this->get('http://internal.test/classement', [
            'X-Forwarded-Host' => 'ligue1.test', 'X-Forwarded-Proto' => 'https',
        ])->assertOk()->assertHeader('Strict-Transport-Security');
    }

    public function test_trusted_proxies_work_after_config_cache_in_production_like_boot(): void
    {
        $cacheFile = sys_get_temp_dir().'/ligue1-config-'.uniqid('', true).'.php';
        $baseEnv = array_filter([
            'PATH' => getenv('PATH') ?: null,
            'SYSTEMROOT' => getenv('SYSTEMROOT') ?: null,
            'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'APP_ENV' => 'production',
            'APP_URL' => 'https://ligue1.test:443',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'ACCOUNTS_ENABLED' => 'false',
            'CANONICAL_HOST_REDIRECT' => 'true',
            'APP_CONFIG_CACHE' => $cacheFile,
        ], static fn ($value) => $value !== null);

        try {
            $cacheProc = new \Symfony\Component\Process\Process(
                [PHP_BINARY, 'artisan', 'config:cache'],
                base_path(),
                [...$baseEnv, 'TRUSTED_PROXIES' => '127.0.0.1'],
            );
            $cacheProc->mustRun();
            $this->assertFileExists($cacheFile);

            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::create('http://internal.test/classement', 'GET', server: [
    'REMOTE_ADDR' => '127.0.0.1',
    'HTTP_X_FORWARDED_HOST' => 'ligue1.test',
    'HTTP_X_FORWARDED_PROTO' => 'https',
    'HTTP_X_FORWARDED_PORT' => '443',
]);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
echo json_encode([
    'status' => $response->getStatusCode(),
    'location' => $response->headers->get('Location'),
    'hsts' => $response->headers->get('Strict-Transport-Security'),
], JSON_THROW_ON_ERROR);
PHP;
            // Intentionnellement sans TRUSTED_PROXIES dans l’env pour prouver la lecture du cache.
            $httpProc = new \Symfony\Component\Process\Process(
                [PHP_BINARY, '-r', $script],
                base_path(),
                $baseEnv,
            );
            $httpProc->mustRun();
            $result = json_decode($httpProc->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(200, $result['status']);
            $this->assertNull($result['location']);
            $this->assertSame('max-age=31536000; includeSubDomains', $result['hsts']);
        } finally {
            if (is_file($cacheFile)) unlink($cacheFile);
        }
    }

    public function test_canonical_host_redirect_honours_explicit_ports_and_ignores_invalid_urls(): void
    {
        config(['seo.canonical_host_redirect' => true, 'app.url' => 'https://LIGUE1.TEST:8443/']);
        $this->get(self::BASE.'/')->assertStatus(301)->assertHeader('Location', self::BASE.':8443/');
        $this->get(self::BASE.':8443/')->assertOk();

        foreach (['ftp://www.ligue1.test', 'https://', ''] as $url) {
            config(['app.url' => $url]);
            $this->get(self::BASE.'/')->assertOk();
        }
    }

    public function test_home_replaces_the_default_tags_and_includes_social_and_structured_data(): void
    {
        $html = $this->get('/?source=test')->assertOk()
            ->assertSee('<title>Ligue 1 Live — Matchs, résultats &amp; classement en direct</title>', false)
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertSee('<link rel="canonical" href="'.self::BASE.'/">', false)
            ->assertSee('<meta property="og:image" content="'.self::BASE.'/images/og-ligue1-live.png">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertDontSee('SearchAction')->getContent();
        $this->assertSame(1, substr_count($html, '<title>'));
        $this->assertSame(1, substr_count($html, '<meta name="description"'));
        $nodes = $this->schemas($html);
        $this->assertSame('fr-FR', $nodes['WebSite']['inLanguage']);
        $this->assertSame(self::BASE.'/', $nodes['WebSite']['url']);
        $this->assertSame('Ligue 1 Live', $nodes['Organization']['name']);
        $this->assertSame(self::BASE.'/icons/icon-512.png', $nodes['Organization']['logo']);
    }

    public function test_public_pages_have_distinct_metadata_and_breadcrumbs(): void
    {
        $titles = $descriptions = [];
        foreach (self::PAGES as $path) {
            $html = $this->get($path)->assertOk()
                ->assertSee('<link rel="canonical" href="'.self::BASE.$path.'">', false)
                ->assertSee('content="index, follow"', false)->getContent();
            $this->assertSame(1, preg_match('~<title>(.+?)</title>~', $html, $title));
            $this->assertSame(1, preg_match('~<meta name="description" content="([^"]+)"~', $html, $description));
            $titles[] = $title[1];
            $descriptions[] = $description[1];
            $items = $this->schemas($html)['BreadcrumbList']['itemListElement'];
            $this->assertSame(self::BASE.$path, end($items)['item']);
        }
        $this->assertCount(count(self::PAGES), array_unique($titles));
        $this->assertCount(count(self::PAGES), array_unique($descriptions));
    }

    public function test_club_aliases_and_numeric_name_endings_resolve_to_the_canonical_team(): void
    {
        foreach ([self::CLUB, '/clubs/81', '/clubs/om'] as $path) {
            $html = $this->get($path)->assertOk()
                ->assertSee('<title>Olympique de Marseille — Matchs, effectif &amp; classement · Ligue 1 Live</title>', false)
                ->assertSee('2026–2027')->assertSee('Orange Vélodrome')->assertSee('6e au classement avec 15 points')
                ->assertSee('<link rel="canonical" href="'.self::BASE.self::CLUB.'">', false)->getContent();
            $nodes = $this->schemas($html);
            $this->assertSame('Olympique de Marseille', $nodes['SportsTeam']['name']);
            $this->assertArrayHasKey('BreadcrumbList', $nodes);
        }
        $this->get('/clubs/stade-brestois-29')->assertOk()
            ->assertSee('<link rel="canonical" href="'.self::BASE.'/clubs/stade-brestois-106">', false);
        $brest = ['id' => 106, 'name' => 'Stade Brestois', 'fullName' => 'Stade Brestois 29'];
        $this->assertSame($brest, Seo::resolveClub('stade-brestois-29', [['id' => 29, 'name' => 'Autre'], $brest]));
        $this->assertSame('saint-etienne-7', Seo::clubSlug(['providerId' => 7, 'fullName' => 'Saint-Étienne']));
        $this->assertSame($brest + ['providerId' => 7], Seo::resolveClub('7', [$brest + ['providerId' => 7]]));
    }

    public function test_match_has_a_canonical_url_and_a_sports_event_in_paris_time(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(12, 0));
        $html = $this->get('/matchs/9001')->assertOk()
            ->assertSee('<link rel="canonical" href="'.self::BASE.self::MATCH.'">', false)
            ->assertSee('journée 9')->assertSee('30 octobre 2026 à 20h45')->assertSee('Score de 1 à 2')->getContent();
        $nodes = $this->schemas($html);
        $event = $nodes['SportsEvent'];
        $this->assertSame(self::BASE.self::MATCH, $event['url']);
        $this->assertSame('2026-10-30T20:45:00+01:00', $event['startDate']);
        $this->assertSame('Football', $event['sport']);
        $this->assertSame('Orange Vélodrome', $event['location']['name']);
        $this->assertSame('Olympique de Marseille', $event['homeTeam']['name']);
        $this->assertSame('Paris Saint-Germain', $event['awayTeam']['name']);
        $this->assertArrayHasKey('BreadcrumbList', $nodes);
        $this->get(self::MATCH)->assertOk();
    }

    public function test_old_team_urls_redirect_directly_to_the_canonical_path(): void
    {
        foreach (['81', 'OM'] as $slug) {
            $this->get('/equipes/'.$slug)->assertStatus(301)->assertRedirect(self::CLUB);
        }
        $this->get('/equipes/Club-Inconnu')->assertStatus(301)->assertRedirect('/clubs/club-inconnu');
    }

    public function test_unknown_routes_return_the_spa_with_a_real_404(): void
    {
        foreach (['/page-inexistante' => 'Page', '/classement/inconnu' => 'Page', '/clubs/club-inexistant-99999' => 'Club',
            '/matchs/999999' => 'Match', '/matchs/pas-un-id' => 'Match'] as $path => $type) {
            $this->get($path)->assertNotFound()->assertSee('<div id="app">', false)
                ->assertSee("<title>$type introuvable · Ligue 1 Live</title>", false)
                ->assertSee('content="noindex, follow"', false)
                ->assertDontSee('rel="canonical"', false)->assertDontSee('og:url');
        }
        $this->get('/up')->assertOk()->assertDontSee('<div id="app">', false);
    }

    public function test_account_and_personal_pages_are_not_indexed(): void
    {
        foreach ([...self::PRIVATE_PAGES, '/mon-equipe'] as $path) {
            $robots = $path === '/mon-equipe' ? 'noindex, follow' : 'noindex, nofollow';
            $this->get($path)->assertOk()->assertSee('<meta name="robots" content="'.$robots.'">', false)
                ->assertDontSee('rel="canonical"', false)->assertDontSee('application/ld+json');
        }
    }

    public function test_cold_cache_returns_503_for_unverified_club_and_match_without_fetching_data(): void
    {
        config(['football.api_football_key' => 'test-key']);
        $this->get('/')->assertOk();
        foreach (['/clubs/81' => 'club', '/matchs/9001' => 'match'] as $path => $type) {
            $response = $this->get($path)->assertStatus(503)
                ->assertHeader('Retry-After', '60')
                ->assertSee('<div id="app">', false)
                ->assertSee("<title>Fiche $type · Ligue 1 Live</title>", false)
                ->assertSee('content="noindex, follow"', false)
                ->assertDontSee('rel="canonical"', false);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }
        $this->get('/matchs/pas-un-id')->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/clubs/')->assertDontSee('/matchs/');
        $this->assertFalse(Cache::has('football:quota:api-football'));
    }

    public function test_partial_cache_merges_clubs_across_standings_and_matches(): void
    {
        config(['football.api_football_key' => 'test-key']);
        $psg = ['id' => 85, 'name' => 'Paris Saint-Germain', 'code' => 'PSG'];
        $om = ['id' => 81, 'name' => 'Olympique de Marseille', 'code' => 'OM', 'stadium' => 'Orange Vélodrome'];
        $ol = ['id' => 80, 'name' => 'Olympique Lyonnais', 'code' => 'OL'];
        $asm = ['id' => 91, 'name' => 'AS Monaco', 'code' => 'ASM'];

        $table = ['league' => ['standings' => [[['team' => $psg, 'rank' => 1, 'points' => 9]]]]];
        Cache::forever('football:response:api-football:'.hash('sha256', 'standings?league=61&season=2026'), [
            'time' => 1770000000000, 'data' => [$table],
        ]);
        Cache::forever('football:summary:api-football:2026:matches', [
            'time' => 1770000001000,
            'data' => [
                ['id' => 101, 'date' => '2026-10-30T20:00:00Z', 'status' => 'NS', 'home' => $psg, 'away' => $om],
                ['id' => 102, 'date' => '2026-10-31T20:00:00Z', 'status' => 'NS', 'home' => $ol, 'away' => $asm],
            ],
        ]);

        $catalog = (new League)->cachedCatalog();
        $this->assertCount(4, $catalog['teams']);
        $this->get('/clubs/80')->assertOk()->assertSee('Olympique Lyonnais');
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach (['/clubs/psg-85', '/clubs/olympique-de-marseille-81', '/clubs/olympique-lyonnais-80', '/clubs/as-monaco-91'] as $clubPath) {
            $this->assertStringContainsString($clubPath, $xml);
        }
        $this->assertFalse(Cache::has('football:quota:api-football'));
    }

    public function test_uppercase_routes_redirect_to_lowercase_and_slugify_matches_unicode_rules(): void
    {
        $this->get('/CLASSEMENT?tri=points')->assertStatus(301)->assertRedirect('/classement?tri=points');
        $this->get('/Clubs/OM')->assertStatus(301)->assertRedirect(self::CLUB);
        $this->get('/Matchs/9001')->assertStatus(301)->assertRedirect(self::MATCH);
        $this->get('/Equipes/81')->assertStatus(301)->assertRedirect(self::CLUB);
        $this->get('/PAGE-INCONNUE')->assertNotFound()->assertDontSee('rel="canonical"', false);
        $this->assertSame('au-coeur-du-jeu', Seo::slugify('Au cœur du jeu'));
        $this->assertSame('l-aeroport-ae-oeuf-strasse', Seo::slugify('L’Aéroport Æ Œuf Straße'));
    }

    public function test_api_football_uses_cached_responses_until_the_team_summary_exists(): void
    {
        config(['football.api_football_key' => 'test-key']);
        $team = ['id' => 7, 'name' => 'FC Nantes'];
        $club = ['team' => $team, 'venue' => ['name' => 'La Beaujoire', 'city' => 'Nantes']];
        $table = ['league' => ['standings' => [[['team' => $team, 'rank' => 1, 'points' => 4]]]]];
        foreach (['teams' => $club, 'standings' => $table] as $path => $data) {
            $key = 'football:response:api-football:'.hash('sha256', $path.'?league=61&season=2026');
            Cache::forever($key, ['time' => 1770000000000, 'data' => [$data]]);
        }
        $this->get('/clubs/7')->assertOk()->assertSee('La Beaujoire, Nantes')->assertSee('1er au classement avec 4 points');
        $summary = 'football:summary:api-football:2026:teams';
        $this->assertFalse(Cache::has($summary));
        Cache::forever($summary, ['time' => 1770000001000, 'data' => [$team + ['stadium' => 'Stade de la Beaujoire']]]);
        $this->get('/clubs/7')->assertOk()->assertSee('Stade de la Beaujoire');
        $this->assertFalse(Cache::has('football:quota:api-football'));
    }

    public function test_highlightly_standings_supply_clubs_without_a_team_summary(): void
    {
        config(['football.provider' => 'highlightly', 'football.highlightly_key' => 'test-key']);
        $row = ['team' => ['id' => 70, 'name' => 'Paris Saint Germain'], 'position' => 2, 'points' => 0];
        $key = 'football:response:highlightly:'.hash('sha256', 'standings?leagueId=52695&season=2026');
        Cache::forever($key, ['time' => 1770000000000, 'data' => [
            'league' => ['id' => 52695, 'season' => 2026], 'groups' => [['standings' => [$row]]],
        ]]);
        $this->get('/clubs/70')->assertOk()->assertSee('Paris Saint-Germain')->assertSee('2e au classement avec 0 points')
            ->assertSee('<link rel="canonical" href="'.self::BASE.'/clubs/psg-70">', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('/clubs/psg-70');
        $this->assertFalse(Cache::has('football:quota:highlightly'));
    }

    public function test_cached_fixtures_supply_distinct_clubs_and_untrusted_text_is_escaped(): void
    {
        config(['football.provider' => 'highlightly', 'football.highlightly_key' => 'test-key']);
        $name = 'A & B "</script><script>alert(1)</script>';
        $fixture = ['id' => 17, 'date' => '2026-07-01T18:00:00Z', 'status' => 'PST',
            'home' => ['id' => 7, 'name' => $name], 'away' => ['id' => 8, 'name' => 'Paris FC']];
        Cache::forever('football:summary:highlightly:2026:matches', ['data' => [$fixture, $fixture], 'time' => 1770000000000]);
        $this->assertCount(2, (new League)->cachedCatalog()['teams']);
        $html = $this->get('/matchs/17')->assertOk()->assertDontSee('<script>alert(1)', false)
            ->assertSee('A &amp; B &quot;&lt;/script&gt;', false)->getContent();
        $event = $this->schemas($html)['SportsEvent'];
        $this->assertSame($name, $event['homeTeam']['name']);
        $this->assertSame('https://schema.org/EventPostponed', $event['eventStatus']);
        $this->assertSame('2026-07-01T20:00:00+02:00', $event['startDate']);
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertSame(1, substr_count($xml, '/matchs/'));
        $this->assertFalse(Cache::has('football:summary:highlightly:2026:teams'));
        $this->assertFalse(Cache::has('football:quota:highlightly'));
    }

    public function test_robots_and_sitemap_only_advertise_public_urls(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=3600, public')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('User-agent: *')->assertSee('Allow: /')->assertSee('Disallow: /api/')
            ->assertSee('Disallow: /administration')->assertSee('Disallow: /mot-de-passe/')
            ->assertSee('Sitemap: '.self::BASE.'/sitemap.xml');
        $this->assertSame([], $robots->headers->getCookies(), '/robots.txt ne doit pas émettre de cookie de session');

        $sitemapResponse = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=1800, public')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame([], $sitemapResponse->headers->getCookies(), '/sitemap.xml ne doit pas émettre de cookie de session');
        $xml = $sitemapResponse->getContent();
        $map = simplexml_load_string($xml);
        $this->assertNotFalse($map);
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $map->getNamespaces()['']);
        $urls = [];
        foreach ($map->url as $entry) {
            $urls[] = (string) $entry->loc;
            $this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, (string) $entry->lastmod));
        }
        $this->assertSame(array_unique($urls), $urls);
        foreach (['/', ...self::PAGES, self::CLUB, self::MATCH] as $path) $this->assertContains(self::BASE.$path, $urls);
        foreach (['/mon-equipe', ...self::PRIVATE_PAGES] as $path) $this->assertStringNotContainsString($path, $xml);

        $llms = $this->get('/llms.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=3600, public')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('# Ligue 1 Live')
            ->assertSee(self::BASE.'/sitemap.xml')
            ->assertSee(self::BASE.self::CLUB);
        $this->assertSame([], $llms->headers->getCookies(), '/llms.txt ne doit pas émettre de cookie de session');

        $homeHtml = $this->get('/')->assertOk()->assertSee('<div id="app"><main', false)->assertSee('Olympique de Marseille')->getContent();
        $this->assertArrayHasKey('ItemList', $this->schemas($homeHtml));
        $aboutHtml = $this->get('/a-propos')->assertOk()->getContent();
        $this->assertArrayHasKey('FAQPage', $this->schemas($aboutHtml));
    }
}
