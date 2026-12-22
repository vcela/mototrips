<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Core\Database;

/** Numbers for the Statistiky page. Every query is bound to the chosen period (Stats::period()). */
final class StatsReport
{
    public function __construct(private readonly array $period)
    {
    }

    private function rows(string $sql, bool $previous = false): array
    {
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($previous ? [$this->period['prevFrom'], $this->period['prevTo']] : [$this->period['from'], $this->period['to']]);
        return $stmt->fetchAll();
    }

    private function value(string $sql, bool $previous = false): float
    {
        return (float) ($this->rows($sql, $previous)[0]['v'] ?? 0);
    }

    /** First measured day, null before the first visit. */
    public function since(): ?string
    {
        $day = Database::pdo()->query('SELECT LEAST(COALESCE((SELECT MIN(day) FROM mt_stat_pageviews), CURDATE()), COALESCE((SELECT MIN(day) FROM mt_stat_daily), CURDATE()))
            FROM (SELECT 1) t WHERE EXISTS (SELECT 1 FROM mt_stat_pageviews) OR EXISTS (SELECT 1 FROM mt_stat_daily)')->fetchColumn();
        return $day ?: null;
    }

    /** Comparing with a period that was measured only in part would invent growth. */
    public function comparable(): bool
    {
        $since = $this->since();
        return $since !== null && $since <= $this->period['prevFrom'];
    }

    /** @return array{current:array<string,float>,previous:?array<string,float>} */
    public function kpis(): array
    {
        $out = ['current' => $this->totals(false), 'previous' => null];
        if ($this->comparable()) {
            $out['previous'] = $this->totals(true);
        }
        return $out;
    }

    private function totals(bool $prev): array
    {
        return [
            // A visitor is known only within one day, so visitors are summed day by day.
            'visitors'  => $this->value('SELECT SUM(c) v FROM (SELECT COUNT(DISTINCT visitor) c FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200 GROUP BY day) t', $prev),
            'visits'    => $this->value('SELECT COUNT(DISTINCT session) v FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200', $prev),
            'pageviews' => $this->value('SELECT COUNT(*) v FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200', $prev),
            'duration'  => $this->value('SELECT AVG(s) v FROM (SELECT SUM(engaged_ms) s FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200 GROUP BY session) t', $prev) / 1000,
            'generated' => $this->value("SELECT COUNT(*) v FROM mt_stat_events WHERE day BETWEEN ? AND ? AND type IN ('trasa', 'dalsi')", $prev),
            'planners'  => $this->value("SELECT COUNT(DISTINCT session) v FROM mt_stat_events WHERE day BETWEEN ? AND ? AND type = 'trasa'", $prev),
            // These two come from their own tables, so they are exact.
            'saved'     => $this->value('SELECT COUNT(*) v FROM mt_routes WHERE DATE(created_at) BETWEEN ? AND ? AND user_id IS NOT NULL', $prev),
            'accounts'  => $this->value("SELECT COUNT(*) v FROM mt_users WHERE DATE(created_at) BETWEEN ? AND ? AND role = 'user'", $prev),
        ];
    }

    /** Visitors and page views per day, or per week for a year. Starts with the first measured day. */
    public function timeline(): array
    {
        $byDay = [];
        foreach ($this->rows('SELECT day, COUNT(DISTINCT visitor) visitors, COUNT(*) pageviews FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200 GROUP BY day') as $row) {
            $byDay[$row['day']] = $row;
        }
        foreach ($this->rows('SELECT day, visitors, pageviews FROM mt_stat_daily WHERE day BETWEEN ? AND ?') as $row) {
            $byDay[$row['day']] ??= $row;
        }
        $points = [];
        $date = new \DateTimeImmutable($this->period['from']);
        $end = new \DateTimeImmutable($this->period['to']);
        while ($date <= $end) {
            $key = $this->period['weekly'] ? $date->modify('monday this week')->format('Y-m-d') : $date->format('Y-m-d');
            $points[$key] ??= ['date' => $key, 'visitors' => 0, 'pageviews' => 0];
            if ($day = $byDay[$date->format('Y-m-d')] ?? null) {
                $points[$key]['visitors'] += (int) $day['visitors'];
                $points[$key]['pageviews'] += (int) $day['pageviews'];
            }
            $date = $date->modify('+1 day');
        }
        return array_values($points);
    }

    /** Visits per source label. */
    public function sources(): array
    {
        return $this->rows('SELECT source name, COUNT(*) visits FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND is_entry = 1 AND status = 200 GROUP BY source ORDER BY visits DESC');
    }

    /** The same folded into TrafficSource::CATEGORIES. */
    public static function sourceTypes(array $sources): array
    {
        $out = [];
        foreach ($sources as $s) {
            $cat = TrafficSource::category($s['name']);
            $out[$cat] ??= ['name' => TrafficSource::CATEGORIES[$cat], 'visits' => 0];
            $out[$cat]['visits'] += (int) $s['visits'];
        }
        usort($out, static fn ($a, $b) => $b['visits'] <=> $a['visits']);
        return $out;
    }

    public function referrers(int $limit = 12): array
    {
        return $this->rows("SELECT ref name, COUNT(*) visits FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND is_entry = 1 AND ref IS NOT NULL GROUP BY ref ORDER BY visits DESC LIMIT $limit");
    }

    public function campaigns(int $limit = 10): array
    {
        return $this->rows("SELECT campaign name, COUNT(*) visits FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND is_entry = 1 AND campaign IS NOT NULL GROUP BY campaign ORDER BY visits DESC LIMIT $limit");
    }

    public function sections(): array
    {
        return $this->rows('SELECT section name, COUNT(*) views, ROUND(AVG(NULLIF(engaged_ms, 0)) / 1000) seconds FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200 GROUP BY section ORDER BY views DESC');
    }

    public function pages(int $limit = 20): array
    {
        return $this->rows("SELECT path name, COUNT(*) views, ROUND(AVG(NULLIF(engaged_ms, 0)) / 1000) seconds
            FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 200 GROUP BY path ORDER BY views DESC LIMIT $limit");
    }

    public function entryPages(int $limit = 20): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT e.path name, COUNT(*) visits, ROUND(AVG(s.n = 1) * 100) bounce
             FROM mt_stat_pageviews e
             JOIN (SELECT session, COUNT(*) n FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? GROUP BY session) s ON s.session = e.session
             WHERE e.day BETWEEN ? AND ? AND e.is_entry = 1 AND e.status = 200
             GROUP BY e.path ORDER BY visits DESC LIMIT $limit"
        );
        $stmt->execute([$this->period['from'], $this->period['to'], $this->period['from'], $this->period['to']]);
        return $stmt->fetchAll();
    }

    /** Visits by a visitor attribute. */
    public function dimension(string $column, int $limit = 10): array
    {
        if (!in_array($column, ['device', 'browser', 'os', 'country', 'browser_lang'], true)) {
            return [];
        }
        return $this->rows("SELECT COALESCE($column, '') name, COUNT(*) visits FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND is_entry = 1 AND status = 200 GROUP BY COALESCE($column, '') ORDER BY visits DESC LIMIT $limit");
    }

    public function events(): array
    {
        return $this->rows('SELECT type name, COUNT(*) times FROM mt_stat_events WHERE day BETWEEN ? AND ? GROUP BY type ORDER BY times DESC');
    }

    /** What exactly was used within one event type: Google Maps or GPX, Facebook or a copied link… */
    public function details(string $type): array
    {
        $stmt = Database::pdo()->prepare('SELECT detail name, COUNT(*) times FROM mt_stat_events WHERE day BETWEEN ? AND ? AND type = ? GROUP BY detail ORDER BY times DESC');
        $stmt->execute([$this->period['from'], $this->period['to'], $type]);
        return $stmt->fetchAll();
    }

    /** Everything stored so far, regardless of the period. @return array<string,int> */
    public static function stored(): array
    {
        return array_map('intval', Database::pdo()->query("SELECT
            (SELECT COUNT(*) FROM mt_users WHERE role = 'user') AS accounts,
            (SELECT COUNT(*) FROM mt_users WHERE role = 'user' AND email_verified_at IS NOT NULL) AS verified,
            (SELECT COUNT(*) FROM mt_routes WHERE user_id IS NOT NULL) AS saved,
            (SELECT COUNT(*) FROM mt_routes WHERE ridden_at IS NOT NULL) AS ridden,
            (SELECT COUNT(*) FROM mt_routes WHERE is_public = 1) AS public,
            (SELECT COUNT(*) FROM mt_route_votes) AS votes,
            (SELECT COUNT(*) FROM mt_poi_ratings) AS ratings")->fetch());
    }

    public function outbound(int $limit = 12): array
    {
        return $this->rows("SELECT detail name, COUNT(*) times FROM mt_stat_events WHERE day BETWEEN ? AND ? AND type = 'odkaz' GROUP BY detail ORDER BY times DESC LIMIT $limit");
    }

    public function notFound(int $limit = 12): array
    {
        return $this->rows("SELECT path name, COUNT(*) hits FROM mt_stat_pageviews WHERE day BETWEEN ? AND ? AND status = 404 GROUP BY path ORDER BY hits DESC LIMIT $limit");
    }

    public function bots(int $limit = 15): array
    {
        return $this->rows("SELECT bot name, kind, SUM(hits) hits FROM mt_stat_bots WHERE day BETWEEN ? AND ? GROUP BY bot, kind ORDER BY hits DESC LIMIT $limit");
    }

    /** Refused reports by reason, biggest first. */
    public function rejected(): array
    {
        return $this->rows('SELECT reason name, SUM(hits) hits FROM mt_stat_filter WHERE day BETWEEN ? AND ? GROUP BY reason ORDER BY hits DESC');
    }

    /** @return array<string,string> path => name; a path that is missing is shown as it is */
    public static function names(): array
    {
        $out = [
            '/' => 'Plánovač', '/trasa' => 'Sdílené trasy mimo hitparádu', '/hitparada' => 'Hitparáda', '/napoveda' => 'Nápověda',
            '/co-prinese-registrace' => 'Co přinese registrace', '/soukromi' => 'Soukromí', '/prihlaseni' => 'Přihlášení',
            '/registrace' => 'Registrace', '/zapomenute-heslo' => 'Zapomenuté heslo', '/profil' => 'Profil', '/moje-trasy' => 'Moje trasy',
        ];
        foreach (Database::pdo()->query('SELECT share_token, name FROM mt_routes WHERE is_public = 1') as $r) {
            $out['/trasa/' . $r['share_token']] = $r['name'];
        }
        return $out;
    }
}
