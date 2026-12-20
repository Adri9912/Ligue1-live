<?php

namespace App\Football;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Seo
{
    private const SITE = 'Ligue 1 Live';
    private const IMAGE = '/images/og-ligue1-live.png';
    private const PAGES = [
        '/' => ['Ligue 1 Live — Matchs, résultats & classement en direct', 'Suivez les matchs de Ligue 1 en direct, consultez les résultats de chaque journée et retrouvez le calendrier et le classement des clubs.'],
        '/actualites' => ['Actualités de Ligue 1', 'Retrouvez les dernières nouvelles du championnat et des clubs français publiées par Maxifoot au cours des dernières 24 heures.'],
        '/classement' => ['Classement de Ligue 1', 'Consultez le classement général de Ligue 1 avec les points, les victoires, la différence de buts et la forme récente de chaque club.'],
        '/classement/attaques' => ['Meilleures attaques de Ligue 1', 'Comparez les attaques des clubs de Ligue 1 selon le nombre de buts marqués depuis le début de la saison.'],
        '/classement/defenses' => ['Meilleures défenses de Ligue 1', 'Découvrez les équipes qui ont encaissé le moins de buts cette saison en Ligue 1.'],
        '/classement/buteurs' => ['Meilleurs buteurs de Ligue 1', 'Retrouvez le classement des buteurs du championnat, leur club et leur nombre de buts en Ligue 1.'],
        '/classement/passeurs' => ['Meilleurs passeurs de Ligue 1', 'Suivez le classement des joueurs qui ont délivré le plus de passes décisives en Ligue 1.'],
        '/clubs' => ['Clubs de Ligue 1', 'Parcourez les clubs de Ligue 1 et consultez leurs effectifs, leurs stades, leurs résultats et leurs prochains matchs.'],
        '/statistiques' => ['Statistiques de Ligue 1', 'Comparez les performances offensives et défensives des équipes et accédez aux classements des joueurs de Ligue 1.'],
        '/retro' => ['Archives de Ligue 1', 'Revivez les saisons passées de Ligue 1 avec les classements finaux, les résultats par journée et les meilleurs joueurs.'],
        '/a-propos' => ['À propos', 'Découvrez le projet indépendant Ligue 1 Live, ses sources de données et le fonctionnement du suivi des matchs et des clubs.'],
        '/contact' => ['Contact', 'Retrouvez les informations de contact de Ligue 1 Live pour proposer une idée ou signaler un problème sur le site.'],
    ];
    private const PRIVATE_PAGES = [
        '/mon-equipe' => 'Mon équipe',
        '/connexion' => 'Connexion',
        '/inscription' => 'Inscription',
        '/mot-de-passe/oublie' => 'Mot de passe oublié',
        '/mot-de-passe/reinitialiser' => 'Nouveau mot de passe',
        '/mon-compte' => 'Mon compte',
        '/administration' => 'Administration',
    ];

    public static function slugify(?string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(Str::ascii($value ?? ''))), '-');
    }

    public static function clubSlug(array $team): string
    {
        $id = (string) ($team['id'] ?? $team['providerId'] ?? '');
        $name = self::slugify(($team['name'] ?? '') ?: ($team['fullName'] ?? ''));
        return $id !== '' && $name !== '' ? "$name-$id" : $id;
    }

    public static function clubPath(array $team): string
    {
        $slug = self::clubSlug($team);
        return $slug === '' ? '/clubs' : '/clubs/'.$slug;
    }

    public static function matchSlug(array $match): string
    {
        if (empty($match['home']['name']) || empty($match['away']['name']) || empty($match['id'])) {
            return (string) ($match['id'] ?? '');
        }
        return self::slugify($match['home']['name']).'-'.self::slugify($match['away']['name']).'-'.$match['id'];
    }

    public static function matchPath(array $match): string
    {
        return '/matchs/'.self::matchSlug($match);
    }

    public static function resolveClub(string $param, array $teams): ?array
    {
        $param = trim($param);
        // Un nom complet peut lui-même se terminer par un nombre (Stade Brestois 29).
        if (!ctype_digit($param)) {
            $slug = self::slugify($param);
            if ($slug === '') return null;
            foreach ($teams as $team) {
                foreach (['name', 'fullName', 'code'] as $field) {
                    if (self::slugify($team[$field] ?? null) === $slug) return $team;
                }
            }
        }
        $id = self::resolveMatchId($param);
        if ($id === null) return null;
        foreach ($teams as $team) {
            if ((int) ($team['id'] ?? -1) === $id || (int) ($team['providerId'] ?? -1) === $id) return $team;
        }
        return null;
    }

    public static function resolveMatchId(string $param): ?int
    {
        return preg_match('/(?:^|-)(\d+)$/', $param, $parts) ? (int) $parts[1] : null;
    }

    public static function resolveMatch(string $param, array $matches): ?array
    {
        $id = self::resolveMatchId($param);
        return $id === null ? null : collect($matches)->firstWhere('id', $id);
    }

    public static function baseUrl(Request $request): string
    {
        return rtrim((string) config('app.url'), '/') ?: $request->getSchemeAndHttpHost();
    }

    private static function meta(string $title, string $description, ?string $canonical = null, array $jsonLd = [],
        int $status = 200, string $robots = 'index, follow', string $ssrHtml = ''): array
    {
        return ['ogType' => 'website', ...compact('status', 'title', 'description', 'robots', 'canonical', 'jsonLd', 'ssrHtml')];
    }

    private static function missing(string $type): array
    {
        return self::meta("$type introuvable · Ligue 1 Live", 'La page demandée est introuvable sur Ligue 1 Live.',
            status: 404, robots: 'noindex, follow');
    }

    private static function unavailable(string $type): array
    {
        return self::meta(
            "Fiche $type · Ligue 1 Live",
            "Les données de ce $type sont temporairement indisponibles sur Ligue 1 Live.",
            status: 503,
            robots: 'noindex, follow',
        );
    }

    public static function lowercaseRedirect(Request $request, League $league): ?string
    {
        $path = '/'.trim($request->path(), '/');
        $lower = strtolower($path);
        if ($lower === $path) return null;

        $target = null;
        if (isset(self::PAGES[$lower]) || isset(self::PRIVATE_PAGES[$lower])) {
            $target = $lower;
        } elseif (preg_match('~^/equipes/([a-z0-9-]+)$~', $lower, $parts)) {
            $team = self::resolveClub($parts[1], $league->cachedCatalog()['teams']);
            $target = $team ? self::clubPath($team) : '/clubs/'.$parts[1];
        } elseif (preg_match('~^/clubs/([a-z0-9-]+)$~', $lower, $parts)) {
            $teams = $league->cachedCatalog()['teams'];
            if (!$teams) {
                $target = $lower;
            } else {
                $team = self::resolveClub($parts[1], $teams);
                if ($team) $target = self::clubPath($team);
            }
        } elseif (preg_match('~^/matchs/([a-z0-9-]+)$~', $lower, $parts) && self::resolveMatchId($parts[1]) !== null) {
            $matches = $league->cachedCatalog()['matches'];
            if (!$matches) {
                $target = $lower;
            } else {
                $match = self::resolveMatch($parts[1], $matches);
                if ($match) $target = self::matchPath($match);
            }
        }

        if ($target === null) return null;
        $query = $request->getQueryString();
        return $query !== null && $query !== '' ? $target.'?'.$query : $target;
    }

    private static function breadcrumbs(string $base, string $path, string $label): array
    {
        $links = ['/' => 'Accueil'];
        $parent = dirname($path);
        if ($parent !== '/' && isset(self::PAGES[$parent])) $links[$parent] = self::PAGES[$parent][0];
        $links[$path] = $label;
        $items = [];
        foreach ($links as $href => $name) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => $name, 'item' => $base.$href];
        }
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function ssrLayout(string $title, string $lead, string $bodyHtml, string $base, array $links = []): string
    {
        $nav = '<nav aria-label="Navigation principale">'
            .'<a href="'.$base.'/">Matchs</a> · '
            .'<a href="'.$base.'/classement">Classement</a> · '
            .'<a href="'.$base.'/clubs">Clubs</a> · '
            .'<a href="'.$base.'/statistiques">Statistiques</a> · '
            .'<a href="'.$base.'/actualites">Actualités</a> · '
            .'<a href="'.$base.'/retro">Rétro</a> · '
            .'<a href="'.$base.'/a-propos">À propos</a>'
            .'</nav>';
        $extraLinks = '';
        if ($links) {
            $items = array_map(fn ($label, $href) => '<li><a href="'.self::escape($href).'">'.self::escape($label).'</a></li>', array_keys($links), $links);
            $extraLinks = '<ul>'.implode('', $items).'</ul>';
        }
        return '<main class="ssr-shell shell" style="max-width:1120px;margin:0 auto;padding:28px 20px;min-height:100svh">'
            .$nav
            .'<article><h1>'.self::escape($title).'</h1>'
            .'<p>'.self::escape($lead).'</p>'
            .$bodyHtml.$extraLinks
            .'</article></main>';
    }

    private static function ssrHomeHtml(string $base, array $catalog): string
    {
        $standings = array_slice($catalog['standings'] ?? [], 0, 8);
        $matches = array_slice($catalog['matches'] ?? [], 0, 12);
        $parts = [];
        if ($matches) {
            $rows = '';
            foreach ($matches as $m) {
                $home = self::escape($m['home']['name'] ?? '');
                $away = self::escape($m['away']['name'] ?? '');
                $score = isset($m['homeGoals'], $m['awayGoals']) ? $m['homeGoals'].' - '.$m['awayGoals'] : ($m['status'] ?? 'À venir');
                $href = self::escape($base.self::matchPath($m));
                $rows .= "<li><a href=\"$href\">$home vs $away</a> ($score)</li>";
            }
            $parts[] = '<section aria-label="Affiches de Ligue 1"><h2>Rencontres récentes et à venir</h2><ul>'.$rows.'</ul></section>';
        }
        if ($standings) {
            $rows = '';
            foreach ($standings as $row) {
                $name = self::escape($row['team']['name'] ?? '');
                $href = self::escape($base.self::clubPath($row['team'] ?? []));
                $rank = (int) ($row['rank'] ?? 0);
                $pts = (int) ($row['points'] ?? 0);
                $rows .= "<li>$rank. <a href=\"$href\">$name</a> — $pts pts</li>";
            }
            $parts[] = '<section aria-label="Classement Top 8"><h2>Classement de Ligue 1</h2><ol>'.$rows.'</ol></section>';
        }
        return self::ssrLayout('Ligue 1 Live — Matchs, résultats & classement en direct', self::PAGES['/'][1], implode('', $parts), $base);
    }

    private static function ssrStandingsHtml(string $base, array $catalog): string
    {
        $rows = '';
        foreach ($catalog['standings'] ?? [] as $row) {
            $rank = (int) ($row['rank'] ?? 0);
            $name = self::escape($row['team']['fullName'] ?? $row['team']['name'] ?? '');
            $pts = (int) ($row['points'] ?? 0);
            $href = self::escape($base.self::clubPath($row['team'] ?? []));
            $rows .= "<tr><td>$rank</td><td><a href=\"$href\">$name</a></td><td>$pts</td></tr>";
        }
        $table = $rows !== '' ? '<table><thead><tr><th>#</th><th>Club</th><th>Pts</th></tr></thead><tbody>'.$rows.'</tbody></table>' : '';
        return self::ssrLayout('Classement de Ligue 1', self::PAGES['/classement'][1], $table, $base);
    }

    private static function ssrClubsIndexHtml(string $base, array $catalog): string
    {
        $items = '';
        foreach ($catalog['teams'] ?? [] as $team) {
            $name = self::escape($team['fullName'] ?? $team['name'] ?? '');
            $href = self::escape($base.self::clubPath($team));
            $items .= "<li><a href=\"$href\">$name</a></li>";
        }
        return self::ssrLayout('Clubs de Ligue 1', self::PAGES['/clubs'][1], $items ? "<ul>$items</ul>" : '', $base);
    }

    private static function faqSchema(): array
    {
        $faqs = [
            ['Qu’est-ce que Ligue 1 Live ?', 'Ligue 1 Live est un site indépendant dédié au suivi du championnat de France de Ligue 1 : scores en direct, calendrier, classement général, domicile et extérieur, effectifs et statistiques.'],
            ['Ligue 1 Live est-il gratuit ?', 'Oui, l’accès aux matchs, classements et fiches clubs ainsi que la création d’un compte personnel avec rappels e-mail avant match sont entièrement gratuits et sans publicité.'],
            ['Comment recevoir un rappel avant les matchs de son club ?', 'Avec un compte gratuit vérifié, vous pouvez suivre un ou plusieurs clubs de Ligue 1 et activer un rappel par e-mail envoyé deux heures avant chaque coup d’envoi.'],
        ];
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($faq) => [
                '@type' => 'Question',
                'name' => $faq[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq[1]],
            ], $faqs),
        ];
    }

    private static function standingsListSchema(string $base, array $catalog): ?array
    {
        $items = [];
        foreach (array_slice($catalog['standings'] ?? [], 0, 18) as $row) {
            $team = $row['team'] ?? [];
            $name = $team['fullName'] ?? $team['name'] ?? '';
            if ($name === '') continue;
            $items[] = [
                '@type' => 'ListItem',
                'position' => (int) ($row['rank'] ?? (count($items) + 1)),
                'name' => $name,
                'url' => $base.self::clubPath($team),
            ];
        }
        if (!$items) return null;
        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => 'Classement de Ligue 1',
            'itemListElement' => $items,
        ];
    }

    public static function resolve(Request $request, League $league): array
    {
        $base = self::baseUrl($request);
        $path = '/'.trim($request->path(), '/');
        if (isset(self::PAGES[$path])) {
            [$label, $description] = self::PAGES[$path];
            if ($path === '/') {
                $catalog = $league->cachedCatalog();
                $schemas = [
                    ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => self::SITE, 'url' => $base.'/', 'inLanguage' => 'fr-FR'],
                    ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => self::SITE, 'url' => $base.'/', 'logo' => $base.'/icons/icon-512.png'],
                ];
                if ($list = self::standingsListSchema($base, $catalog)) $schemas[] = $list;
                return self::meta($label, $description, $base.'/', $schemas, ssrHtml: self::ssrHomeHtml($base, $catalog));
            }
            if ($path === '/classement') {
                $catalog = $league->cachedCatalog();
                $schemas = [self::breadcrumbs($base, $path, $label)];
                if ($list = self::standingsListSchema($base, $catalog)) $schemas[] = $list;
                return self::meta($label.' · '.self::SITE, $description, $base.$path, $schemas, ssrHtml: self::ssrStandingsHtml($base, $catalog));
            }
            if ($path === '/clubs') {
                $catalog = $league->cachedCatalog();
                return self::meta($label.' · '.self::SITE, $description, $base.$path, [self::breadcrumbs($base, $path, $label)], ssrHtml: self::ssrClubsIndexHtml($base, $catalog));
            }
            if ($path === '/a-propos') {
                return self::meta($label.' · '.self::SITE, $description, $base.$path, [self::breadcrumbs($base, $path, $label), self::faqSchema()], ssrHtml: self::ssrLayout($label, $description, '', $base));
            }
            return self::meta($label.' · '.self::SITE, $description, $base.$path, [self::breadcrumbs($base, $path, $label)], ssrHtml: self::ssrLayout($label, $description, '', $base));
        }
        if (isset(self::PRIVATE_PAGES[$path])) {
            $title = self::PRIVATE_PAGES[$path].' · '.self::SITE;
            return self::meta($title, $title, robots: $path === '/mon-equipe' ? 'noindex, follow' : 'noindex, nofollow');
        }
        if (preg_match('~^/clubs/([a-z0-9-]+)$~', $path, $parts)) {
            $catalog = $league->cachedCatalog();
            if (!$catalog['teams']) return self::unavailable('club');
            $team = self::resolveClub($parts[1], $catalog['teams']);
            return $team ? self::clubMeta($base, $team, $catalog) : self::missing('Club');
        }
        if (preg_match('~^/matchs/([a-z0-9-]+)$~', $path, $parts)) {
            if (self::resolveMatchId($parts[1]) === null) return self::missing('Match');
            $matches = $league->cachedCatalog()['matches'];
            if (!$matches) return self::unavailable('match');
            $match = self::resolveMatch($parts[1], $matches);
            return $match ? self::matchMeta($base, $match) : self::missing('Match');
        }
        return self::missing('Page');
    }

    private static function clubMeta(string $base, array $team, array $catalog): array
    {
        $path = self::clubPath($team);
        $name = $team['fullName'] ?? $team['name'];
        $season = $catalog['season'];
        $description = "$name en Ligue 1, saison {$season}–".($season + 1).'.';
        $place = implode(', ', array_filter([$team['stadium'] ?? null, $team['city'] ?? null]));
        if ($place !== '') $description .= " $place.";
        $row = collect($catalog['standings'])->firstWhere('team.id', $team['id'] ?? $team['providerId']);
        if (isset($row['rank'])) $description .= ' '.($row['rank'] == 1 ? '1er' : $row['rank'].'e').' au classement';
        if (isset($row['points'])) $description .= (isset($row['rank']) ? ' avec ' : ' ').$row['points'].($row['points'] == 1 ? ' point' : ' points');
        if (isset($row['rank']) || isset($row['points'])) $description .= '.';
        $description .= ' Retrouvez les matchs, les résultats et l’effectif du club.';
        $schema = ['@context' => 'https://schema.org', '@type' => 'SportsTeam', 'name' => $name, 'sport' => 'Football', 'url' => $base.$path];
        if (!empty($team['logo'])) $schema['logo'] = $team['logo'];
        return self::meta("$name — Matchs, effectif & classement · Ligue 1 Live", $description, $base.$path,
            [$schema, self::breadcrumbs($base, $path, $name)],
            ssrHtml: self::ssrLayout($name, $description, '', $base));
    }

    private static function matchMeta(string $base, array $match): array
    {
        $path = self::matchPath($match);
        $home = $match['home']['name'];
        $away = $match['away']['name'];
        $name = "$home – $away";
        $date = CarbonImmutable::parse($match['date'])->setTimezone('Europe/Paris');
        $description = "$name en Ligue 1";
        if (isset($match['round'])) $description .= ', journée '.$match['round'];
        $description .= ' le '.$date->locale('fr')->isoFormat('D MMMM YYYY [à] HH[h]mm');
        $venue = $match['venue'] ?? null;
        if ($venue) $description .= ($match['venueSource'] ?? null) === 'club' ? " (stade habituel du club, $venue)" : ", $venue";
        $description .= '.';
        if (isset($match['homeGoals'], $match['awayGoals'])) $description .= " Score de {$match['homeGoals']} à {$match['awayGoals']}.";
        $status = match ($match['status'] ?? null) {
            'PST', 'SUSP' => 'EventPostponed',
            'CANC', 'ABD' => 'EventCancelled',
            default => 'EventScheduled',
        };
        $event = [
            '@context' => 'https://schema.org', '@type' => 'SportsEvent', 'name' => $name,
            'startDate' => $date->toIso8601String(), 'eventStatus' => 'https://schema.org/'.$status, 'sport' => 'Football',
            'homeTeam' => ['@type' => 'SportsTeam', 'name' => $home],
            'awayTeam' => ['@type' => 'SportsTeam', 'name' => $away], 'url' => $base.$path,
        ];
        if ($venue && ($match['venueSource'] ?? null) !== 'club') $event['location'] = ['@type' => 'Place', 'name' => $venue];
        return self::meta("$name · Ligue 1 Live", $description, $base.$path, [$event, self::breadcrumbs($base, $path, $name)], ssrHtml: self::ssrLayout($name, $description, '', $base));
    }

    public static function inject(string $html, array $meta, string $baseUrl): string
    {
        $escape = static fn (string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $tags = ['<title>'.$escape($meta['title']).'</title>'];
        $verification = trim((string) config('seo.google_site_verification', ''));
        if ($verification !== '') {
            $tags[] = '<meta name="google-site-verification" content="'.$escape($verification).'">';
        }
        $image = $baseUrl.self::IMAGE;
        $attributes = [
            'description' => $meta['description'], 'robots' => $meta['robots'],
            'og:type' => $meta['ogType'], 'og:locale' => 'fr_FR', 'og:site_name' => self::SITE,
            'og:title' => $meta['title'], 'og:description' => $meta['description'],
            'og:image' => $image, 'og:image:width' => '1200', 'og:image:height' => '630',
            'og:image:alt' => 'Ligue 1 Live — Matchs, résultats et classement en direct',
            'twitter:card' => 'summary_large_image', 'twitter:title' => $meta['title'],
            'twitter:description' => $meta['description'], 'twitter:image' => $image,
        ];
        if ($meta['canonical'] !== null) {
            $tags[] = '<link rel="canonical" href="'.$escape($meta['canonical']).'">';
            $attributes['og:url'] = $meta['canonical'];
        }
        foreach ($attributes as $key => $value) {
            $attr = str_starts_with($key, 'og:') ? 'property' : 'name';
            $tags[] = '<meta '.$attr.'="'.$key.'" content="'.$escape($value).'">';
        }
        if ($meta['jsonLd']) {
            $json = json_encode($meta['jsonLd'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
            $tags[] = '<script type="application/ld+json">'.$json.'</script>';
        }
        $html = preg_replace(['~<title\b[^>]*>.*?</title>~is', '~<meta\b[^>]*\bname\s*=\s*["\']description["\'][^>]*>~i'], '', $html);
        $head = implode("\n    ", $tags)."\n";
        if (!empty($meta['ssrHtml'])) {
            $html = str_replace('<div id="app"></div>', '<div id="app">'.$meta['ssrHtml'].'</div>', $html);
        }
        $end = stripos($html, '</head>');
        if ($end !== false) return substr_replace($html, $head, $end, 0);

        // Garde le doctype en tête même avec un gabarit minimal sans <head>.
        preg_match('~^\s*(?:<!doctype[^>]*>\s*)?(?:<html\b[^>]*>\s*)?~i', $html, $prefix);
        return substr_replace($html, '<head>'.$head.'</head>', strlen($prefix[0]), 0);
    }

    public static function robotsTxt(string $baseUrl): string
    {
        return implode("\n", [
            'User-agent: *', 'Allow: /', 'Disallow: /api/', 'Disallow: /administration',
            'Disallow: /mon-compte', 'Disallow: /connexion', 'Disallow: /inscription',
            'Disallow: /mot-de-passe/', '', 'Sitemap: '.$baseUrl.'/sitemap.xml', '',
        ]);
    }

    public static function llmsTxt(string $baseUrl, array $catalog): string
    {
        $season = (int) ($catalog['season'] ?? date('Y'));
        $nextSeason = $season + 1;
        $isDemo = ($catalog['mode'] ?? '') === 'demo';
        $lines = [
            '# Ligue 1 Live',
            '',
            '> Suivi indépendant du championnat de France de Ligue 1 : matchs en direct, résultats par journée, classement général et domicile/extérieur, fiches clubs, effectifs et statistiques.',
            '',
            '- Site principal : '.$baseUrl.'/',
            '- Plan du site XML : '.$baseUrl.'/sitemap.xml',
            '- Saison suivie : '.$season.'–'.$nextSeason.($isDemo ? ' (catalogue de démonstration hors ligne)' : ''),
            '',
            '## Pages principales',
            '',
        ];
        foreach (self::PAGES as $path => [$title, $desc]) {
            $lines[] = '- ['.$title.']('.$baseUrl.$path.'): '.$desc;
        }
        $teams = $catalog['teams'] ?? [];
        if ($teams) {
            $lines[] = '';
            $lines[] = '## Clubs de Ligue 1';
            $lines[] = '';
            foreach (array_slice($teams, 0, 18) as $team) {
                $name = $team['fullName'] ?? $team['name'] ?? '';
                if ($name === '') continue;
                $lines[] = '- ['.$name.']('.$baseUrl.self::clubPath($team).')';
            }
        }
        $lines[] = '';
        $lines[] = '## Sources officielles et fournisseurs';
        $lines[] = '';
        $lines[] = '- Matchs, classements et compositions : Highlightly / API-Football';
        $lines[] = '- Effectifs : BALLDONTLIE ; Portraits : TheSportsDB ; Actualités : Maxifoot ; Palmarès : LFP.';
        return implode("\n", $lines)."\n";
    }

    public static function sitemapXml(string $baseUrl, array $catalog): string
    {
        $paths = array_keys(self::PAGES);
        foreach ($catalog['teams'] as $team) $paths[] = self::clubPath($team);
        foreach ($catalog['matches'] as $match) $paths[] = self::matchPath($match);

        $lastmod = isset($catalog['updatedAt'])
            ? CarbonImmutable::createFromTimestampMs($catalog['updatedAt'])->toIso8601String()
            : gmdate(DATE_ATOM, filemtime(__FILE__));
        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach (array_unique($paths) as $path) {
            $url = htmlspecialchars($baseUrl.$path, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml[] = "  <url><loc>$url</loc><lastmod>$lastmod</lastmod></url>";
        }
        $xml[] = '</urlset>';
        return implode("\n", $xml)."\n";
    }
}
