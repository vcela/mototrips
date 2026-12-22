<?php

namespace App\Services\Stats;

/**
 * Turns "where did this reader come from" into one short, stable label — the
 * referrer's domain or the utm_source, folded into a known name (google,
 * seznam, facebook, chatgpt, …) so l.facebook.com and m.facebook.com don't
 * split one source into three. Only the domain is ever kept, never the path.
 */
final class TrafficSource
{
    /** label => [display name, category] for everything that isn't a bare domain. */
    public const KNOWN = [
        'direct'     => ['Přímo / bez odkazu', 'direct'],
        'internal'   => ['Z jiné stránky webu', 'internal'],
        'newsletter' => ['Newsletter', 'email'],
        'email'      => ['E-mail', 'email'],
        'google'     => ['Google', 'search'],
        'seznam'     => ['Seznam', 'search'],
        'bing'       => ['Bing', 'search'],
        'duckduckgo' => ['DuckDuckGo', 'search'],
        'ecosia'     => ['Ecosia', 'search'],
        'yahoo'      => ['Yahoo', 'search'],
        'facebook'   => ['Facebook', 'social'],
        'instagram'  => ['Instagram', 'social'],
        'pinterest'  => ['Pinterest', 'social'],
        'youtube'    => ['YouTube', 'social'],
        'x'          => ['X (Twitter)', 'social'],
        'reddit'     => ['Reddit', 'social'],
        'linkedin'   => ['LinkedIn', 'social'],
        'tiktok'     => ['TikTok', 'social'],
        'chatgpt'    => ['ChatGPT', 'ai'],
        'perplexity' => ['Perplexity', 'ai'],
        'gemini'     => ['Gemini', 'ai'],
        'copilot'    => ['Copilot', 'ai'],
        'claude'     => ['Claude', 'ai'],
    ];

    public const CATEGORIES = [
        'search'   => 'Vyhledávače',
        'social'   => 'Sociální sítě',
        'ai'       => 'AI asistenti',
        'email'    => 'Newsletter a e-mail',
        'web'      => 'Odkazy z jiných webů',
        'direct'   => 'Přímo / bez odkazu',
        'internal' => 'Proklik v rámci webu',
    ];

    /** Order matters: gemini.google.com and mail.google.com before plain google. */
    private const RULES = [
        '~(^|\.)gemini\.google\.|^gemini$~'                                  => 'gemini',
        '~^mail\.google\.|(^|\.)email\.seznam\.cz$|^outlook\.|com\.google\.android\.gm$~' => 'email',
        '~newsletter|mailerlite|mlsend~'                                     => 'newsletter',
        '~(^|\.)google(\.[a-z]{2,3}){1,2}$|^google$|googlequicksearchbox~'   => 'google',
        '~(^|\.)seznam\.cz$|^seznam$~'                                       => 'seznam',
        '~(^|\.)bing\.com$|^bing$~'                                          => 'bing',
        '~(^|\.)duckduckgo\.com$|^duckduckgo$~'                              => 'duckduckgo',
        '~(^|\.)ecosia\.org$|^ecosia$~'                                      => 'ecosia',
        '~(^|\.)yahoo\.com$|^yahoo$~'                                        => 'yahoo',
        '~(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$|^(facebook|fb)$~' => 'facebook',
        '~(^|\.)instagram\.com$|^(instagram|ig)$~'                           => 'instagram',
        '~(^|\.)pinterest\.[a-z.]+$|^pin\.it$|^pinterest$~'                  => 'pinterest',
        '~(^|\.)(youtube\.com|youtu\.be)$|^youtube$~'                        => 'youtube',
        '~^(t\.co|twitter\.com|x\.com)$|^(twitter|x)$~'                      => 'x',
        '~(^|\.)reddit\.com$|^reddit$~'                                      => 'reddit',
        '~(^|\.)(linkedin\.com|lnkd\.in)$|^linkedin$~'                       => 'linkedin',
        '~(^|\.)tiktok\.com$|^tiktok$~'                                      => 'tiktok',
        '~^(chatgpt\.com|chat\.openai\.com)$|^chatgpt$|^openai$~'            => 'chatgpt',
        '~(^|\.)perplexity\.ai$|^perplexity$~'                               => 'perplexity',
        '~^copilot\.microsoft\.com$|^copilot$~'                              => 'copilot',
        '~^claude\.ai$|^claude$~'                                            => 'claude',
    ];

    /**
     * @param string $referrer  document.referrer as the browser reported it
     * @param string $ownHost   this site's host, so in-site clicks read as internal
     */
    public static function detect(string $referrer, string $utmSource, string $utmMedium, string $ownHost): string
    {
        if (strtolower(trim($utmMedium)) === 'email') {
            return 'newsletter';
        }

        $utm = self::clean(strtolower(trim($utmSource)));
        if ($utm !== '') {
            return self::match(self::stripPrefix($utm)) ?? $utm;
        }

        $host = self::clean(strtolower((string) parse_url(trim($referrer), PHP_URL_HOST)));
        if ($host === '') {
            return 'direct';
        }
        $host = self::stripPrefix($host);
        if ($host === self::stripPrefix(strtolower($ownHost))) {
            return 'internal';
        }
        return self::match($host) ?? $host;
    }

    public static function name(string $label): string
    {
        return self::KNOWN[$label][0] ?? $label;
    }

    public static function category(string $label): string
    {
        return self::KNOWN[$label][1] ?? 'web';
    }

    private static function match(string $value): ?string
    {
        foreach (self::RULES as $re => $label) {
            if (preg_match($re, $value)) {
                return $label;
            }
        }
        return null;
    }

    private static function stripPrefix(string $host): string
    {
        return (string) preg_replace('~^(www|m|l|lm|mobile)\.~', '', $host);
    }

    private static function clean(string $value): string
    {
        return substr((string) preg_replace('~[^a-z0-9._-]~', '', $value), 0, 80);
    }
}
