<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auth\Auth;
use App\Services\Data\RouteRepository;

/**
 * Visit and usage statistics (Statistiky). The same module as on Andyho cestopisy, without articles.
 *
 * Only real people count. A page view is stored only when the browser script
 * public/assets/js/navstevy.js confirms it, and only when all of this holds:
 *  - the page was really shown: visible for 2 s or the visitor touched, clicked,
 *    scrolled or pressed a key (prefetched and background pages never report),
 *  - the report carries the signature the server put into that very page, at most
 *    6 hours old,
 *  - it comes from this site, from an ordinary browser, and not from the owner,
 *  - the same visitor has not sent more than 150 page views that day.
 *
 * Privacy: no cookies and no IP addresses are stored. A visitor is a hash of a
 * daily random salt, the IP and the user agent, so days cannot be linked.
 *
 * Statistics must never break the site: every entry point swallows its errors,
 * which also covers the time before the migration has run.
 */
final class Stats
{
    private const SESSION_TIMEOUT = 1800;
    private const RETENTION_DAYS = 400;
    private const DAILY_CAP = 150;
    private const TOKEN_MAX_AGE = 21600;
    private const GEOIP = __DIR__ . '/../../../storage/geo/geoip-country.mmdb';

    /** Event type => label. "detail" is one of DETAILS, or the target domain for odkaz. */
    public const EVENT_TYPES = [
        'trasa'   => 'Vygenerované trasy',
        'dalsi'   => 'Další návrhy',
        'misto'   => 'Přidané místo do trasy',
        'ulozeni' => 'Uložená trasa',
        'sdileni' => 'Sdílení',
        'export'  => 'Trasa do navigace',
        'hvezdy'  => 'Hodnocení místa',
        'odkaz'   => 'Odchod na jiný web',
        'mail'    => 'Klik na e-mail',
    ];

    public const DETAILS = [
        'loop' => 'Okruh', 'a2b' => 'Z A do B', 'google' => 'Google Maps', 'waze' => 'Waze', 'gpx' => 'GPX',
        'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp', 'x' => 'X', 'kopie' => 'Zkopírovaný odkaz', 'telefon' => 'Nabídka telefonu',
    ];

    private const EVENTS_PER_VISIT = 100;

    /** Pages whose address carries somebody's private token; they are not measured at all. */
    private const PRIVATE_PAGES = '~^/(nove-heslo|overit-email|statistiky|sprava)(/|$)~';

    private const SECTIONS = [
        '' => 'planovac', 'trasa' => 'trasa', 'hitparada' => 'hitparada', 'napoveda' => 'info', 'co-prinese-registrace' => 'info', 'soukromi' => 'info',
        'prihlaseni' => 'ucet', 'registrace' => 'ucet', 'zapomenute-heslo' => 'ucet', 'profil' => 'ucet', 'moje-trasy' => 'ucet',
    ];

    public const SECTION_LABELS = [
        'planovac'  => 'Plánovač',
        'trasa'     => 'Stránky tras',
        'hitparada' => 'Hitparáda',
        'info'      => 'Nápověda a informace',
        'ucet'      => 'Účet a moje trasy',
        'stranka'   => 'Ostatní',
        '404'       => 'Nenalezené stránky',
    ];

    /** Known crawlers: user agent fragment => [name, kind]. More specific names first. */
    private const CRAWLERS = [
        'GPTBot' => ['GPTBot (OpenAI)', 'ai'],
        'OAI-SearchBot' => ['OAI-SearchBot (ChatGPT)', 'ai'],
        'ChatGPT-User' => ['ChatGPT-User', 'ai'],
        'ClaudeBot' => ['ClaudeBot (Anthropic)', 'ai'],
        'Claude-User' => ['Claude-User (Anthropic)', 'ai'],
        'Claude-SearchBot' => ['Claude-SearchBot (Anthropic)', 'ai'],
        'PerplexityBot' => ['PerplexityBot', 'ai'],
        'Perplexity-User' => ['Perplexity-User', 'ai'],
        'Google-Extended' => ['Google-Extended (Gemini)', 'ai'],
        'GoogleOther' => ['GoogleOther', 'ai'],
        'Applebot-Extended' => ['Applebot-Extended', 'ai'],
        'meta-externalagent' => ['Meta-ExternalAgent', 'ai'],
        'Bytespider' => ['Bytespider (ByteDance)', 'ai'],
        'CCBot' => ['CCBot (Common Crawl)', 'ai'],
        'MistralAI-User' => ['MistralAI-User', 'ai'],
        'DuckAssistBot' => ['DuckAssistBot', 'ai'],
        'Amazonbot' => ['Amazonbot', 'ai'],
        'Googlebot' => ['Googlebot', 'search'],
        'Google-InspectionTool' => ['Google (kontrola URL)', 'search'],
        'bingbot' => ['Bingbot', 'search'],
        'SeznamBot' => ['SeznamBot', 'search'],
        'DuckDuckBot' => ['DuckDuckBot', 'search'],
        'YandexBot' => ['YandexBot', 'search'],
        'Applebot' => ['Applebot', 'search'],
        'Baiduspider' => ['Baiduspider', 'search'],
        'facebookexternalhit' => ['Facebook (náhled odkazu)', 'other'],
        'WhatsApp' => ['WhatsApp (náhled odkazu)', 'other'],
        'AhrefsBot' => ['AhrefsBot (SEO)', 'other'],
        'SemrushBot' => ['SemrushBot (SEO)', 'other'],
        'MJ12bot' => ['MJ12bot (SEO)', 'other'],
        'DotBot' => ['DotBot (SEO)', 'other'],
        'PetalBot' => ['PetalBot', 'other'],
        'DataForSeoBot' => ['DataForSeoBot (SEO)', 'other'],
    ];

    /** Anything that is not a person in an ordinary browser. */
    private const BOT_PATTERN = '~bot\b|bot[/;_\-]|crawl|spider|slurp|fetch|scan|monitor|preview|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|statuscake|siteimprove|screaming|archiver|curl|wget|python|java/|go-http|libwww|scrapy|okhttp|axios|node-fetch|undici|httpclient|phantom|puppeteer|playwright|selenium|electron/|cypress|facebookexternalhit|embedly|whatsapp|telegram|discord|slack|skype|vkshare|^mozilla/5\.0$~i';

    public const REJECT_REASONS = [
        'robot'  => 'Robot nebo skript (podle prohlížeče)',
        'cizi'   => 'Hlášení odjinud než z tohoto webu',
        'podpis' => 'Neplatný nebo prošlý podpis stránky',
        'sprava' => 'Přihlášená správa webu',
        'limit'  => 'Přes 150 stránek za den od jednoho návštěvníka',
        'data'   => 'Poškozená data',
    ];

    public const PERIODS = [
        '7d'  => [7, '7 dní'],
        '30d' => [30, '30 dní'],
        '3m'  => [91, '3 měsíce'],
        '12m' => [365, '12 měsíců'],
    ];

    /** True once the migration has run. */
    public static function ready(): bool
    {
        return (bool) self::value("SHOW TABLES LIKE 'mt_stat_meta'");
    }

    // ------------------------------------------------------------------ page

    /** The measuring script for the page being rendered. */
    public static function tag(int $status = 200): string
    {
        $path = (new Request())->path;
        if (preg_match(self::PRIVATE_PAGES, $path) || Auth::isOwner()) {
            return '';
        }
        try {
            $ts = (string) time();
            return '<script src="' . e(asset('js/navstevy.js')) . '" defer data-u="' . e(url('/api/navsteva')) . '" data-s="' . $status
                . '" data-t="' . e($ts . '.' . self::sign($ts, $path, $status)) . '"></script>';
        } catch (\Throwable $e) {
            error_log('Stats: ' . $e->getMessage());
            return '';
        }
    }

    private static function sign(string $ts, string $path, int $status): string
    {
        return substr(hash_hmac('sha256', "$ts|$status|$path", self::metaOnce('secret')), 0, 24);
    }

    /** Called from public/index.php after the response is out: notes pages read by known crawlers. */
    public static function logCrawler(Request $request, Response $response): void
    {
        if ($request->method !== 'GET' || $response->status() !== 200
            || preg_match('~^/api(/|$)|\.(txt|xml|png)$|/gpx$~', $request->path)) {
            return;
        }
        $bot = self::crawler((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($bot === null) {
            return;
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            self::count('mt_stat_bots', ['day' => date('Y-m-d'), 'bot' => $bot[0], 'kind' => $bot[1]]);
        } catch (\Throwable $e) {
            error_log('Stats: ' . $e->getMessage());
        }
    }

    // --------------------------------------------------------------- collect

    /** POST /api/navsteva from navstevy.js. Answers 204 whatever happens. */
    public function collect(Request $request, array $params): Response
    {
        try {
            self::handle(json_decode((string) file_get_contents('php://input', false, null, 0, 4096), true));
        } catch (\Throwable $e) {
            error_log('Stats: ' . $e->getMessage());
        }
        return new Response('', 204, ['Cache-Control' => 'no-store']);
    }

    public static function handle(mixed $data): void
    {
        $type = is_array($data) ? ($data['t'] ?? '') : '';
        $reason = self::refuse($data);
        if ($reason !== null) {
            // Only page views are tallied; a refused page view has no time or clicks after it.
            if ($type === 'pv') {
                self::reject($reason);
            }
            return;
        }
        match ($type) {
            'pv'    => self::pageview($data),
            'time'  => self::engaged($data['id'], (int) ($data['ms'] ?? 0)),
            'ev'    => self::event($data['id'], self::clean($data['k'] ?? '', 12), self::clean($data['d'] ?? '', 100)),
            default => null,
        };
    }

    /** Why a report from the browser is refused, or null when it may be stored. */
    private static function refuse(mixed $data): ?string
    {
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
        if ($site !== null && $site !== 'same-origin') {
            return 'cizi';
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if ($origin !== null && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== self::host()) {
            return 'cizi';
        }
        if (!is_array($data) || !is_string($data['id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $data['id'])) {
            return 'data';
        }
        if (self::isBot((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) || trim((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) === '') {
            return 'robot';
        }
        return Auth::isOwner() ? 'sprava' : null;
    }

    private static function pageview(array $data): void
    {
        $path = self::path(self::clean($data['p'] ?? '/', 2000));
        $status = (int) ($data['s'] ?? 200) === 404 ? 404 : 200;

        [$ts, $sig] = array_pad(explode('.', self::clean($data['k'] ?? '', 60), 2), 2, '');
        if (!ctype_digit($ts) || abs(time() - (int) $ts) > self::TOKEN_MAX_AGE || !hash_equals(self::sign($ts, $path, $status), $sig)) {
            self::reject('podpis');
            return;
        }

        // A trip that is not in the chart is known only to those who have its link.
        if (preg_match('~^/trasa/([a-f0-9]{16})$~', $path, $m) && empty(RouteRepository::byToken($m[1])['is_public'])) {
            $path = '/trasa';
        }
        $path = mb_substr($path, 0, 190);

        $now = time();
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $visitor = substr(hash('sha256', self::dailySalt() . '|' . $ip . '|' . $ua), 0, 24);

        if ((int) self::value('SELECT COUNT(*) FROM mt_stat_pageviews WHERE visitor = ?', [$visitor]) >= self::DAILY_CAP) {
            self::reject('limit');
            return;
        }

        // The visit goes on while the visitor was active within the last half hour.
        $last = self::rows('SELECT session, ts, source FROM mt_stat_pageviews WHERE visitor = ? ORDER BY ts DESC, id DESC LIMIT 1', [$visitor])[0] ?? null;
        $isEntry = $last === null || $now - (int) $last['ts'] > self::SESSION_TIMEOUT;

        $referrer = self::clean($data['r'] ?? '', 500);
        [$us, $um, $uc] = array_map(static fn (string $k): string => self::clean($data[$k] ?? '', 80), ['us', 'um', 'uc']);
        $here = TrafficSource::detect($referrer, $us, $um, self::host());
        // Further pages keep the source the visit came from; a visit resumed from an open tab came from nowhere.
        $source = $isEntry ? ($here === 'internal' ? 'direct' : $here) : (string) $last['source'];
        $agent = self::agent($ua);
        $browserLang = strtolower(substr(self::clean($data['l'] ?? '', 10), 0, 2));

        self::run(
            'INSERT IGNORE INTO mt_stat_pageviews (pv_key, ts, day, visitor, session, is_entry, path, section, status, source, ref, campaign, device, browser, os, browser_lang, country)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['id'], $now, date('Y-m-d', $now), $visitor, $isEntry ? bin2hex(random_bytes(12)) : $last['session'], $isEntry ? 1 : 0,
                $path, self::section($path, $status), $status, $source,
                $isEntry ? self::refPage($referrer, $here) : null,
                $isEntry && $us !== '' ? implode(' / ', array_filter([$us, $um, $uc], 'strlen')) : null,
                $agent['device'], $agent['browser'], $agent['os'],
                preg_match('/^[a-z]{2}$/', $browserLang) ? $browserLang : null,
                GeoIp::country($ip, self::GEOIP),
            ]
        );
        self::maintenance();
    }

    private static function engaged(string $id, int $ms): void
    {
        // At most 30 minutes per page, longer is a forgotten tab.
        self::run(
            'UPDATE mt_stat_pageviews SET engaged_ms = GREATEST(engaged_ms, ?) WHERE pv_key = ? AND ts > ?',
            [max(0, min($ms, 1_800_000)), $id, time() - 7200]
        );
    }

    private static function event(string $id, string $type, string $detail): void
    {
        if (!isset(self::EVENT_TYPES[$type])) {
            return;
        }
        $detail = $type === 'odkaz'
            ? (string) preg_replace('~^www\.|[^a-z0-9.-]~', '', strtolower($detail))
            : (isset(self::DETAILS[$detail]) ? $detail : '');
        $pv = self::rows('SELECT session, path FROM mt_stat_pageviews WHERE pv_key = ? AND ts > ?', [$id, time() - self::TOKEN_MAX_AGE])[0] ?? null;
        if ($pv === null || (int) self::value('SELECT COUNT(*) FROM mt_stat_events WHERE session = ?', [$pv['session']]) >= self::EVENTS_PER_VISIT) {
            return;
        }
        // The same link twice in an hour of one visit is one event; trips and exports all count.
        if (in_array($type, ['odkaz', 'mail'], true)
            && self::value('SELECT 1 FROM mt_stat_events WHERE session = ? AND type = ? AND detail = ? AND ts > ? LIMIT 1', [$pv['session'], $type, $detail, time() - 3600])) {
            return;
        }
        self::run(
            'INSERT INTO mt_stat_events (ts, day, session, path, type, detail) VALUES (?, ?, ?, ?, ?, ?)',
            [time(), date('Y-m-d'), $pv['session'], $pv['path'], $type, $detail]
        );
    }

    private static function reject(string $reason): void
    {
        self::count('mt_stat_filter', ['day' => date('Y-m-d'), 'reason' => $reason]);
    }

    /** Adds one to a daily counter table. */
    private static function count(string $table, array $key): void
    {
        $marks = implode(', ', array_fill(0, count($key), '?'));
        self::run("INSERT INTO $table (" . implode(', ', array_keys($key)) . ", hits) VALUES ($marks, 1) ON DUPLICATE KEY UPDATE hits = hits + 1", array_values($key));
    }

    /** Daily totals for the long-term history and removal of old detail, once a day. */
    private static function maintenance(): void
    {
        $today = date('Y-m-d');
        if (self::meta('maintenance_day') === $today) {
            return;
        }
        self::run('INSERT INTO mt_stat_meta (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['maintenance_day', $today]);
        self::run(
            'INSERT IGNORE INTO mt_stat_daily (day, visitors, visits, pageviews)
             SELECT day, COUNT(DISTINCT visitor), COUNT(DISTINCT session), COUNT(*)
             FROM mt_stat_pageviews WHERE day < ? AND status = 200 GROUP BY day',
            [$today]
        );
        $limit = date('Y-m-d', strtotime('-' . self::RETENTION_DAYS . ' days'));
        foreach (['mt_stat_pageviews', 'mt_stat_events', 'mt_stat_bots', 'mt_stat_filter'] as $table) {
            self::run("DELETE FROM $table WHERE day < ?", [$limit]);
        }
    }

    private static function dailySalt(): string
    {
        $name = 'salt_' . date('Y-m-d');
        if (self::meta($name) === null) {
            self::run("DELETE FROM mt_stat_meta WHERE name LIKE 'salt\\_%' AND name <> ?", [$name]);
        }
        return self::metaOnce($name);
    }

    /** A random value created on first use and the same from then on. */
    private static function metaOnce(string $name): string
    {
        $value = self::meta($name);
        if ($value === null) {
            self::run('INSERT IGNORE INTO mt_stat_meta (name, value) VALUES (?, ?)', [$name, bin2hex(random_bytes(16))]);
            $value = (string) self::meta($name);
        }
        return $value;
    }

    private static function meta(string $name): ?string
    {
        $v = self::value('SELECT value FROM mt_stat_meta WHERE name = ?', [$name]);
        return $v === false ? null : (string) $v;
    }

    // ------------------------------------------------------------ classifying

    /** @return array{0:string,1:string}|null */
    public static function crawler(string $ua): ?array
    {
        foreach (self::CRAWLERS as $needle => $bot) {
            if (stripos($ua, $needle) !== false) {
                return $bot;
            }
        }
        return null;
    }

    public static function isBot(string $ua): bool
    {
        return trim($ua) === '' || self::crawler($ua) !== null || preg_match(self::BOT_PATTERN, trim($ua)) === 1;
    }

    public static function section(string $path, int $status = 200): string
    {
        return $status === 404 ? '404' : (self::SECTIONS[explode('/', ltrim($path, '/'))[0]] ?? 'stranka');
    }

    /** location.pathname => the app's own path, the same shape as Request::$path. */
    public static function path(string $pathname): string
    {
        $path = (string) parse_url($pathname, PHP_URL_PATH);
        $base = (string) config('base', '');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        return '/' . trim(rawurldecode($path), '/');
    }

    /** The page that links here: domain and path, never the query. Search engines and webmails say nothing useful. */
    private static function refPage(string $referrer, string $source): ?string
    {
        $host = (string) preg_replace('~^www\.~', '', strtolower((string) parse_url($referrer, PHP_URL_HOST)));
        if ($host === '' || !in_array(TrafficSource::category($source), ['web', 'social', 'ai'], true)) {
            return null;
        }
        return mb_substr($host . rtrim((string) parse_url($referrer, PHP_URL_PATH), '/'), 0, 250);
    }

    /** @return array{device:string,browser:string,os:string} */
    private static function agent(string $ua): array
    {
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Jiný',
        };
        $browser = match (true) {
            str_contains($ua, 'FBAN') || str_contains($ua, 'FBAV') => 'Aplikace Facebook',
            str_contains($ua, 'Instagram') => 'Aplikace Instagram',
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'SznProhlizec') => 'Seznam prohlížeč',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Jiný',
        };
        $tablet = str_contains($ua, 'iPad') || str_contains($ua, 'Tablet') || (str_contains($ua, 'Android') && !str_contains($ua, 'Mobile'));
        $device = $tablet ? 'Tablet' : (preg_match('/Mobi|iPhone/', $ua) ? 'Mobil' : 'Počítač');
        return ['device' => $device, 'browser' => $browser, 'os' => $os];
    }

    private static function clean(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim(strip_tags(mb_convert_encoding($value, 'UTF-8', 'UTF-8'))), 0, $max) : '';
    }

    private static function host(): string
    {
        return strtolower((string) parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    }

    // --------------------------------------------------------------- database

    private static function run(string $sql, array $params = []): int
    {
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    private static function rows(string $sql, array $params = []): array
    {
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** First column of the first row, false when there is none. */
    private static function value(string $sql, array $params = []): mixed
    {
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    // -------------------------------------------------------------- reporting

    /** The last N days including today, and the equally long period before. */
    public static function period(string $key): array
    {
        $key = isset(self::PERIODS[$key]) ? $key : '30d';
        [$days, $label] = self::PERIODS[$key];
        $today = new \DateTimeImmutable('today');
        return [
            'key'      => $key,
            'label'    => $label,
            'weekly'   => $days > 91,
            'from'     => $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d'),
            'to'       => $today->format('Y-m-d'),
            'prevFrom' => $today->modify('-' . (2 * $days - 1) . ' days')->format('Y-m-d'),
            'prevTo'   => $today->modify('-' . $days . ' days')->format('Y-m-d'),
        ];
    }
}
