<?php
/** @var bool $ready @var array $period @var App\Services\Stats\StatsReport $report */
use App\Services\Data\ApiUsage;
use App\Services\Stats\Stats;
use App\Services\Stats\StatsReport;
use App\Services\Stats\StatsView;
use App\Services\Stats\TrafficSource;

$layout = 'layouts.app';
$bodyClass = 'page';
$names = $ready ? StatsReport::names() : [];

$num = static fn (float|int $v): string => number_format((float) $v, 0, ',', "\u{00A0}");
$date = static fn (string $d, bool $year = true): string => date($year ? 'j. n. Y' : 'j. n.', strtotime($d));
$duration = static fn (float $s): string => $s >= 60 ? sprintf('%d min %02d s', intdiv((int) round($s), 60), (int) round($s) % 60) : sprintf('%d s', (int) round($s));

$pageLabel = static fn (string $path): string => $path === '/trasa' ? e($names[$path])
    : '<a href="' . e(url($path)) . '" target="_blank" rel="noopener">' . e($names[$path] ?? $path) . '</a>';
$detailLabel = static fn (string $d): string => e(Stats::DETAILS[$d] ?? 'neurčeno');
$intl = class_exists(Locale::class);
$countryLabel = static fn (string $c): string => $c === '' ? 'Neznámá' : e(($intl ? Locale::getDisplayRegion('-' . $c, 'cs') : '') ?: $c);
$langLabel = static fn (string $c): string => $c === '' ? 'Neznámý' : e(($intl ? Locale::getDisplayLanguage($c, 'cs') : '') ?: $c);

/** One list in a card. $fmt turns the raw name into HTML; without it the name is escaped. */
$table = static function (string $title, array $rows, array $cols, ?callable $fmt = null, string $note = '', string $empty = 'Za toto období zatím nic.') use ($num): void {
    $keys = array_keys($cols);
    $max = $rows ? max(array_map(static fn (array $r): float => (float) $r[$keys[1]], $rows)) : 0;
    $suffix = ['seconds' => ' s', 'bounce' => ' %']; ?>
    <section class="st-panel">
        <div class="st-panel__head"><h3 class="st-panel__title"><?= e($title) ?></h3></div>
        <div class="st-panel__body">
            <?php if (!$rows): ?><p class="form__help"><?= e($empty) ?></p><?php else: ?>
            <div class="st-scroll"><table class="st-table">
                <thead><tr><?php foreach ($cols as $k => $label): ?><th scope="col"<?= $k === $keys[0] ? '' : ' class="st-table__num"' ?>><?= e($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <th scope="row"><?= $fmt ? $fmt((string) $r['name']) : e((string) $r['name']) ?><?= StatsView::bar((float) $r[$keys[1]], $max) ?></th>
                    <?php foreach (array_slice($keys, 1) as $k): ?><td class="st-table__num"><?= $r[$k] === null ? '–' : $num((float) $r[$k]) . ($suffix[$k] ?? '') ?></td><?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
            <?php if ($note !== ''): ?><p class="form__help"><?= e($note) ?></p><?php endif; ?>
        </div>
    </section>
<?php };
?>
<main id="main" class="page__main page__main--wide">
    <p class="page__kicker">Jen pro správce</p>
    <h1 class="page__title">Statistiky</h1>
<?php if (!$ready): ?>
    <div class="alert alert--info" role="status"><p>V databázi chybí tabulky statistik. Klikni na „Aktualizovat databázi“ ve <a href="<?= e(url('/sprava')) ?>">správě</a>, měření pak začne samo.</p></div>
<?php else: ?>
    <?php
    $since = $report->since();
    $kpis = $report->kpis();
    [$c, $p] = [$kpis['current'], $kpis['previous']];
    /** Change against the previous period; nothing when that one was not measured whole. */
    $delta = static function (string $key, bool $lowerIsBetter = false) use ($c, $p): string {
        if ($p === null || $p[$key] <= 0) {
            return '';
        }
        $change = ($c[$key] - $p[$key]) / $p[$key] * 100;
        $tone = abs($change) < 0.5 ? 'flat' : (($lowerIsBetter ? $change < 0 : $change > 0) ? 'up' : 'down');
        return ' <span class="st-delta st-delta--' . $tone . '">' . ($change >= 0 ? '+' : '−') . number_format(abs($change), 0, ',', '')
            . ' %<span class="u-visually-hidden"> proti předchozímu období</span></span>';
    };
    $sources = $report->sources();
    $tiles = [
        ['Návštěvníci', $num($c['visitors']), $delta('visitors'), 'lidé, každý den zvlášť'],
        ['Návštěvy', $num($c['visits']), $delta('visits'), 'po půl hodině nečinnosti nová'],
        ['Zobrazené stránky', $num($c['pageviews']), $delta('pageviews'), ''],
        ['Průměrná návštěva', $duration($c['duration']), $delta('duration'), 'web opravdu před očima'],
        ['Vygenerované trasy', $num($c['generated']), $delta('generated'), 'včetně dalších návrhů'],
        ['Zkusili plánovat', $num($c['visits'] > 0 ? min(100, $c['planners'] / $c['visits'] * 100) : 0) . ' %', '', 'podíl návštěv s aspoň jednou trasou'],
        ['Uložené trasy', $num($c['saved']), $delta('saved'), 'v účtech, i ty tvoje'],
        ['Nové účty', $num($c['accounts']), $delta('accounts'), ''],
    ];
    ?>
    <div class="st-head">
        <p class="form__help">
            <?= e($date($period['from'])) ?> až <?= e($date($period['to'])) ?>
            <?php if ($p !== null): ?>· srovnání s <?= e($date($period['prevFrom'], false)) ?> až <?= e($date($period['prevTo'])) ?>
            <?php elseif ($since): ?>· měří se od <?= e($date($since)) ?>, srovnání přibude, až bude celé předchozí období<?php endif; ?>
        </p>
        <nav class="tabs" aria-label="Období">
            <?php foreach (Stats::PERIODS as $key => [, $label]): ?>
            <a class="tabs__item" href="?obdobi=<?= e($key) ?>"<?= $key === $period['key'] ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>

    <?php if (!$since): ?>
    <div class="alert alert--info" role="status">Měření běží. První čísla se tu ukážou po prvních návštěvách webu.</div>
    <?php endif; ?>

    <div class="st-kpis">
        <?php foreach ($tiles as [$label, $value, $change, $hint]): ?>
        <div class="stat">
            <span class="stat__value"><?= e($value) ?><?= $change ?></span>
            <span class="stat__label"><?= e($label) ?><?php if ($hint !== ''): ?><span class="st-hint"><?= e($hint) ?></span><?php endif; ?></span>
        </div>
        <?php endforeach; ?>
    </div>

    <section class="st-panel">
        <div class="st-panel__head"><h2 class="st-panel__title">Návštěvnost <?= $period['weekly'] ? 'po týdnech' : 'po dnech' ?></h2></div>
        <div class="st-panel__body"><?= StatsView::chart($report->timeline(), ['pageviews' => 'Zobrazené stránky', 'visitors' => 'Návštěvníci'], $period['weekly']) ?></div>
    </section>

    <h2 class="st-subtitle">Odkud lidé přicházejí</h2>
    <div class="st-grid">
        <?php $table('Druh zdroje', StatsReport::sourceTypes($sources), ['name' => 'Zdroj', 'visits' => 'Návštěvy']); ?>
        <?php $table('Konkrétní zdroje', array_slice($sources, 0, 12), ['name' => 'Zdroj', 'visits' => 'Návštěvy'], static fn (string $s): string => e(TrafficSource::name($s))); ?>
        <?php $table('Stránky, které na web odkazují', $report->referrers(), ['name' => 'Stránka', 'visits' => 'Návštěvy'], null, '', 'Zatím nikdo nepřišel přes odkaz z jiného webu.'); ?>
        <?php $table('Kampaně (UTM)', $report->campaigns(), ['name' => 'Zdroj / médium / kampaň', 'visits' => 'Návštěvy'], null, '', 'Žádné návštěvy z označených odkazů.'); ?>
    </div>

    <h2 class="st-subtitle">Co si prohlížejí</h2>
    <div class="st-grid">
        <?php $table('Nejnavštěvovanější stránky', $report->pages(), ['name' => 'Stránka', 'views' => 'Zobrazení', 'seconds' => 'Průměrně'], $pageLabel); ?>
        <?php $table('Kde návštěva začala', $report->entryPages(), ['name' => 'Stránka', 'visits' => 'Návštěvy', 'bounce' => 'Hned odešli'], $pageLabel, '„Hned odešli“ = podíl návštěv, které skončily na té jedné stránce.'); ?>
        <?php $table('Části webu', $report->sections(), ['name' => 'Část', 'views' => 'Zobrazení', 'seconds' => 'Průměrně'], static fn (string $s): string => e(Stats::SECTION_LABELS[$s] ?? $s)); ?>
    </div>

    <h2 class="st-subtitle">Jak aplikaci používají</h2>
    <div class="st-grid">
        <?php $table('Akce', $report->events(), ['name' => 'Akce', 'times' => 'Počet'], static fn (string $t): string => e(Stats::EVENT_TYPES[$t] ?? $t)); ?>
        <?php $table('Jaké trasy plánují', $report->details('trasa'), ['name' => 'Typ', 'times' => 'Počet'], $detailLabel); ?>
        <?php $table('Kam si trasu posílají', $report->details('export'), ['name' => 'Kam', 'times' => 'Počet'], $detailLabel); ?>
        <?php $table('Kde sdílejí', $report->details('sdileni'), ['name' => 'Kde', 'times' => 'Počet'], $detailLabel, 'Trasy i celý web dohromady.'); ?>
        <?php $table('Kam z webu odcházejí', $report->outbound(), ['name' => 'Web', 'times' => 'Prokliků'], null, '', 'Zatím nikdo neklikl na odkaz ven.'); ?>
        <?php $table('Nefunkční adresy (404)', $report->notFound(), ['name' => 'Adresa', 'hits' => 'Zobrazení'], null, 'Lidé, kteří přišli na neexistující adresu.', 'Nikdo nenarazil na neexistující stránku.'); ?>
    </div>

    <?php $stored = StatsReport::stored(); ?>
    <section class="st-panel">
        <div class="st-panel__head"><h2 class="st-panel__title">Celkem v databázi</h2></div>
        <div class="st-panel__body"><dl class="facts">
            <dt>Účty</dt><dd><?= $num($stored['accounts']) ?>, z toho s potvrzeným e-mailem <?= $num($stored['verified']) ?></dd>
            <dt>Uložené trasy</dt><dd><?= $num($stored['saved']) ?>, projetých <?= $num($stored['ridden']) ?></dd>
            <dt>Hitparáda</dt><dd><?= $num($stored['public']) ?> tras, <?= $num($stored['votes']) ?> hlasů</dd>
            <dt>Hodnocení míst</dt><dd><?= $num($stored['ratings']) ?></dd>
            <dt>Výpočty tras dnes</dt><dd><?= $num(ApiUsage::today('ors')) ?> z <?= $num(ApiUsage::DAILY_LIMITS['ors']) ?> (denní limit openrouteservice)</dd>
        </dl></div>
    </section>

    <h2 class="st-subtitle">Kdo jsou</h2>
    <div class="st-grid st-grid--thirds">
        <?php $table('Země', $report->dimension('country'), ['name' => 'Země', 'visits' => 'Návštěvy'], $countryLabel); ?>
        <?php $table('Jazyk prohlížeče', $report->dimension('browser_lang'), ['name' => 'Jazyk', 'visits' => 'Návštěvy'], $langLabel); ?>
        <?php $table('Zařízení', $report->dimension('device'), ['name' => 'Zařízení', 'visits' => 'Návštěvy']); ?>
        <?php $table('Prohlížeč', $report->dimension('browser'), ['name' => 'Prohlížeč', 'visits' => 'Návštěvy']); ?>
        <?php $table('Systém', $report->dimension('os'), ['name' => 'Systém', 'visits' => 'Návštěvy']); ?>
    </div>

    <h2 class="st-subtitle">Co se nepočítá</h2>
    <div class="st-grid">
        <?php $kinds = ['ai' => 'AI', 'search' => 'vyhledávač', 'other' => 'ostatní']; ?>
        <?php $table('Známí roboti', array_map(static fn (array $r): array => ['name' => $r['name'] . ' · ' . ($kinds[$r['kind']] ?? $r['kind'])] + $r, $report->bots()), ['name' => 'Robot', 'hits' => 'Stránek'], null, 'Vyhledávače a AI, které web čtou. Do návštěv se nikdy nepočítají.', 'Zatím žádný robot.'); ?>
        <?php $table('Odfiltrovaná hlášení', $report->rejected(), ['name' => 'Důvod', 'hits' => 'Počet'], static fn (string $r): string => e(Stats::REJECT_REASONS[$r] ?? $r), '', 'Nic se nemuselo odfiltrovat.'); ?>
    </div>

    <p class="form__help">Tvoje návštěvy se nepočítají, dokud jsi přihlášený jako správce.</p>
    <p class="form__help">Měří se bez cookies a bez ukládání IP adres, návštěvníka web pozná jen v rámci jednoho dne. Podrobnosti se drží 13 měsíců, denní součty natrvalo.
        Země podle databáze <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> (CC BY 4.0).</p>
<?php endif; ?>
</main>
