<?php

declare(strict_types=1);

// Self-check of accounts, saved trips, votes, ratings and statistics. Runs in a transaction and leaves nothing in the DB.
// Usage: php tests/accounts_check.php (local DB with data and migrations, no network)

use App\Core\Database;
use App\Services\Auth\Accounts;
use App\Services\Data\PoiRatings;
use App\Services\Data\RouteRepository;
use App\Services\Geo\Polyline;
use App\Services\Stats\Stats;

require __DIR__ . '/../app/bootstrap.php';

$ok = static function (bool $cond, string $what): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: $what\n");
        Database::pdo()->inTransaction() && Database::pdo()->rollBack();
        exit(1);
    }
};
$db = Database::pdo();
$db->beginTransaction();

$a = (int) Accounts::create('check-a@example.test', 'dlouhe heslo 1', 'A');
$b = (int) Accounts::create('check-b@example.test', 'dlouhe heslo 2', 'B');
$ok($a > 0 && $b > 0, 'accounts are created');
$ok(Accounts::create('CHECK-A@example.test', 'dlouhe heslo 3', 'X') === null, 'e-mail is unique regardless of case');
$ok(Accounts::passwordProblem('kratke') !== null && Accounts::passwordProblem('dlouhe heslo') === null, 'password length');

$token = Accounts::issueToken($a, 'verify', 60);
$ok(Accounts::checkToken($token, 'reset', false) === null, 'token of another type is refused');
$ok(Accounts::checkToken(substr($token, 0, -1) . (str_ends_with($token, '0') ? '1' : '0'), 'verify', true) === null, 'changed token is refused');
$ok(Accounts::checkToken($token, 'verify', true) === $a && Accounts::checkToken($token, 'verify', true) === null, 'token works once');
$ok(Accounts::checkToken(Accounts::issueToken($a, 'reset', -5), 'reset', false) === null, 'expired token is refused');

$trip = [
    'id' => bin2hex(random_bytes(8)), 'mode' => 'loop', 'kind' => 'fun', 'score' => 77, 'from' => [50.0, 15.0], 'to' => [50.0, 15.0],
    'geometry' => Polyline::encode([[50.0, 15.0], [50.1, 15.1], [50.0, 15.2], [50.0, 15.0]]),
    'stats' => ['distance_km' => 42.4, 'duration_min' => 61, 'ascent_m' => 500, 'descent_m' => 500],
    'pois' => [['name' => 'Kunětická hora', 'offset_m' => 100]], 'stretches' => [], 'links' => [], 'profile' => [],
];
$ok(RouteRepository::save($trip['id'], $a) === null, 'an unknown trip cannot be saved');
RouteRepository::remember($trip, ['target_type' => 'km', 'target_value' => 40]);
$t1 = (string) RouteRepository::save($trip['id'], $a);
$ok($t1 !== '' && RouteRepository::save($trip['id'], $a) === $t1, 'saving twice gives the same trip');
$ok(RouteRepository::savedTokens($a) === [$trip['id'] => $t1] && RouteRepository::savedTokens($b) === [], 'the planner knows my saved trips only');
$anon = (string) RouteRepository::save($trip['id'], null);
$ok($anon !== $t1 && RouteRepository::save($trip['id'], null) === $anon, 'anonymous sharing has its own trip');
$row = RouteRepository::byToken($t1);
$ok($row['user_id'] === $a && $row['fun_score'] === 77 && str_contains($row['name'], '42 km'), 'saved trip');

RouteRepository::update($row['id'], ['name' => 'Moje', 'notes' => 'tajné', 'ridden_at' => '2026-05-01', 'rating' => 5]);
$copy = RouteRepository::byToken(RouteRepository::copy(RouteRepository::byToken($t1), $b));
$ok($copy['user_id'] === $b && $copy['notes'] === null && $copy['ridden_at'] === null && !$copy['is_public'], 'a copy has no private notes');
$ok(RouteRepository::totals($a)['ridden'] === 1 && RouteRepository::totals($a)['km'] === 42 && RouteRepository::totals($b)['ridden'] === 0, 'totals');
$ok(count(RouteRepository::forUser($a, 'neprojete')) === 0 && count(RouteRepository::forUser($a, 'projete')) === 1, 'filters');

$inChart = static fn (): bool => in_array($t1, array_column(RouteRepository::chart('oblibene', 1000), 'share_token'), true);
$ok(!$inChart(), 'a private trip is not in the chart');
RouteRepository::setPublic($row['id'], true);
RouteRepository::toggleVote($row['id'], $b);
$ok($inChart() && RouteRepository::byToken($t1)['votes'] === 1 && RouteRepository::hasVoted($row['id'], $b), 'public trip and a vote');
RouteRepository::toggleVote($row['id'], $b);
$ok(RouteRepository::byToken($t1)['votes'] === 0, 'a vote can be taken back');

$osm = (string) $db->query('SELECT osm_id FROM mt_pois LIMIT 1')->fetchColumn();
$ok(!PoiRatings::rate($a, 'n0', 5) && PoiRatings::rate($a, $osm, 5) && PoiRatings::rate($b, $osm, 2), 'only known places are rated');
$sum = PoiRatings::summary([$osm], $a)[$osm];
$ok($sum['mine'] === 5 && $sum['count'] >= 2, 'rating summary');

Accounts::delete($a);
$ok(RouteRepository::byToken($t1) === null && RouteRepository::byToken($anon) !== null, 'trips go with the account');

$ok(Stats::isBot('curl/8.0') && !Stats::isBot('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0 Safari/537.36'), 'bots');
$ok(Stats::path((string) config('base') . '/hitparada/') === '/hitparada' && Stats::section('/') === 'planovac', 'paths');

$db->rollBack();
echo "OK\n";
