<?php

declare(strict_types=1);

namespace App\Services\Data;

/**
 * Photo of a place: Wikidata "image" (P18) → thumbnail, author and licence from Wikimedia Commons.
 * Results, including "no photo", are cached for 30 days.
 */
final class PoiPhoto
{
    private const TTL = 30 * 86400;

    /** @return array{url:string,page:string,author:string,license:string}|null */
    public static function forWikidata(string $qid): ?array
    {
        if (!preg_match('/^Q\d{1,12}$/', $qid)) {
            return null;
        }
        $cached = ApiCache::get('photo', $qid);
        if ($cached !== null) {
            return json_decode($cached, true) ?: null;
        }

        $photo = null;
        $info = [];
        $claims = self::get('https://www.wikidata.org/w/api.php?' . http_build_query([
            'action' => 'wbgetclaims', 'entity' => $qid, 'property' => 'P18', 'format' => 'json',
        ]));
        $file = $claims['claims']['P18'][0]['mainsnak']['datavalue']['value'] ?? null;
        if (is_string($file)) {
            $info = self::get('https://commons.wikimedia.org/w/api.php?' . http_build_query([
                'action' => 'query', 'titles' => 'File:' . $file, 'prop' => 'imageinfo',
                'iiprop' => 'url|extmetadata', 'iiurlwidth' => 480, 'format' => 'json',
            ]));
            $ii = current($info['query']['pages'] ?? [])['imageinfo'][0] ?? null;
            if (is_array($ii) && preg_match('~^https://(upload|thumb)\.wikimedia\.org/~', (string) ($ii['thumburl'] ?? ''))) {
                $meta = $ii['extmetadata'] ?? [];
                $photo = [
                    'url'     => $ii['thumburl'],
                    'page'    => (string) ($ii['descriptionurl'] ?? ''),
                    'author'  => mb_substr(trim(html_entity_decode(strip_tags((string) ($meta['Artist']['value'] ?? '')))), 0, 80),
                    'license' => mb_substr(trim(strip_tags((string) ($meta['LicenseShortName']['value'] ?? ''))), 0, 40),
                ];
            }
        }
        // Only a definite answer is cached; a network failure is retried next time.
        if ($claims !== null && $info !== null) {
            ApiCache::put('photo', $qid, (string) json_encode($photo), self::TTL);
        }
        return $photo;
    }

    private static function get(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT      => 'MotoTrips/0.1 (trip planner; PHP curl)',
        ]);
        $raw = curl_exec($ch);
        $ok = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
        curl_close($ch);
        return $ok && is_string($raw) ? json_decode($raw, true) : null;
    }
}
