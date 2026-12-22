<?php
/**
 * @var array $trip @var bool $isMine @var bool $voted @var array $ratings @var array|null $user @var string $mapyKey
 */
$layout = 'layouts.app';
$bodyClass = 'page';
$styles = [asset('vendor/leaflet/leaflet.css')];
$scripts = ['vendor/leaflet/leaflet.js', 'js/trip.js'];
$d = $trip['data'];
$page = url('/trasa/' . $trip['share_token']);
$km = round($trip['distance_m'] / 1000);
$min = intdiv($trip['duration_s'], 60);
$time = intdiv($min, 60) . ' h ' . sprintf('%02d', $min % 60) . ' min';
$description = ($trip['mode'] === 'loop' ? 'Okruh' : 'Trasa') . " na motorku: $km km, $time jízdy, stoupání {$trip['ascent_m']} m, zábava {$trip['fun_score']} ze 100. Otevři v Google Maps, Waze nebo stáhni GPX.";
$shareImage = absolute_url('/trasa/' . $trip['share_token'] . '/nahled.png');
$fmtKm = static fn (float $v): string => str_replace('.', ',', (string) ($v >= 100 ? round($v) : round($v, 1))) . ' km';
$pois = $d['pois'] ?? [];
$links = $d['links'] ?? null;
$profile = $d['profile'] ?? [];
if ($trip['is_public']) {
    $jsonLd = [
        '@type' => 'TouristTrip', 'name' => $trip['name'], 'description' => $description, 'url' => absolute_url('/trasa/' . $trip['share_token']),
        'image' => $shareImage, 'touristType' => 'Motorkáři', 'inLanguage' => 'cs',
    ];
    if ($trip['author']) {
        $jsonLd['provider'] = ['@type' => 'Person', 'name' => $trip['author']];
    }
}
$mapPois = array_map(static fn (array $p): array => ['lat' => $p['lat'], 'lng' => $p['lng'], 'name' => $p['name'] ?: $p['label'], 'type' => $p['type']], $pois);
?>
<main id="main" class="page__main">
    <p class="page__kicker"><?= $trip['mode'] === 'loop' ? 'Okruh' : 'Trasa z A do B' ?><?= $trip['is_public'] && $trip['author'] ? ' · ' . e($trip['author']) : '' ?></p>
    <h1 class="page__title"><?= e($trip['name']) ?></h1>
    <ul class="tiles">
        <li class="tiles__item"><b><?= $km ?> km</b> délka</li>
        <li class="tiles__item"><b><?= $time ?></b> jízdy</li>
        <li class="tiles__item"><b><?= number_format($trip['ascent_m'], 0, ',', "\u{00A0}") ?> m</b> stoupání</li>
        <li class="tiles__item"><b><?= $trip['fun_score'] ?>/100</b> zábava</li>
    </ul>

    <div class="trip-map" id="trip-map" role="region" aria-label="Mapa trasy"
         data-geometry="<?= e($trip['geometry']) ?>" data-mode="<?= e($trip['mode']) ?>" data-mapy-key="<?= e($mapyKey) ?>"
         data-pois="<?= e((string) json_encode($mapPois, JSON_UNESCAPED_UNICODE)) ?>"></div>

    <div class="trip-actions">
        <?php if ($links): ?>
        <a class="btn btn--dark btn--small" href="<?= e($links['google']) ?>" target="_blank" rel="noopener" data-stat="export" data-stat-detail="google"><?= icon('nav') ?>Google Maps</a>
        <a class="btn btn--outline btn--small" href="<?= e($links['waze'][0]) ?>" target="_blank" rel="noopener" data-stat="export" data-stat-detail="waze"><?= icon('nav') ?>Waze</a>
        <?php endif; ?>
        <a class="btn btn--outline btn--small" href="<?= e($page . '/gpx') ?>" data-stat="export" data-stat-detail="gpx"><?= icon('download') ?>GPX</a>
        <?php if (!$isMine): ?>
        <form method="post" action="<?= e($page) ?>">
            <?php if ($user): ?><?= csrf_field() ?><?php endif; ?>
            <button class="btn btn--accent btn--small" name="akce" value="kopie"><?= icon('bookmark') ?>Uložit do mých tras</button>
        </form>
        <?php endif; ?>
        <?php if ($trip['is_public'] && !$isMine): ?>
        <form method="post" action="<?= e($page) ?>">
            <?php if ($user): ?><?= csrf_field() ?><?php endif; ?>
            <button class="btn btn--outline btn--small" name="akce" value="hlas" aria-pressed="<?= $voted ? 'true' : 'false' ?>"><?= icon('heart') ?><?= $voted ? 'Líbí se ti' : 'Líbí se mi' ?> (<?= $trip['votes'] ?>)</button>
        </form>
        <?php elseif ($trip['is_public']): ?>
        <p class="trip-actions__votes"><?= icon('heart') ?> Líbí se: <?= $trip['votes'] ?></p>
        <?php endif; ?>
        <?php if ($trip['is_public'] && !$isMine && ($user['role'] ?? '') === 'owner'): ?>
        <form method="post" action="<?= e($page) ?>"><?= csrf_field() ?><button class="btn btn--outline btn--small" name="akce" value="skryt">Vyřadit z hitparády</button></form>
        <?php endif; ?>
    </div>

    <?php if ($links && $links['google_stages']): ?>
    <details class="detail__stages"><summary>Google Maps po etapách (<?= count($links['google_stages']) ?>)</summary><ol>
        <?php foreach ($links['google_stages'] as $i => $u): ?><li><a href="<?= e($u) ?>" target="_blank" rel="noopener">Etapa <?= $i + 1 ?></a></li><?php endforeach; ?>
    </ol></details>
    <?php endif; ?>
    <?php if ($links && count($links['waze']) > 1): ?>
    <details class="detail__stages"><summary>Waze bod po bodu (<?= count($links['waze']) ?>)</summary><ol>
        <?php foreach ($links['waze'] as $i => $u): ?><li><a href="<?= e($u) ?>" target="_blank" rel="noopener"><?= $i === count($links['waze']) - 1 ? 'Cíl' : 'Bod ' . ($i + 1) ?></a></li><?php endforeach; ?>
    </ol></details>
    <?php endif; ?>
    <p class="detail__note">Google Maps a Waze si trasu přepočítají po svém. Přesně ji přenese jen GPX.</p>

    <section class="page__section" aria-labelledby="share-title">
        <h2 id="share-title" class="page__subtitle">Sdílet trasu</h2>
        <?= \App\Core\View::partial('partials.share', ['shareUrl' => absolute_url('/trasa/' . $trip['share_token']), 'shareText' => $trip['name'] . " na motorku, $km km"]) ?>
        <?php if ($isMine): ?><p class="detail__note">Kdo má odkaz, uvidí celou trasu i s místem startu. Poznámky, datum a tvoje hodnocení nevidí.</p><?php endif; ?>
    </section>

    <?php if ($isMine): ?>
    <section class="page__section" aria-labelledby="diary-title">
        <h2 id="diary-title" class="page__subtitle">Můj zápis</h2>
        <form class="form card" method="post" action="<?= e($page) ?>">
            <?= csrf_field() ?>
            <div class="form__field">
                <label class="form__label" for="trip-name">Název</label>
                <input class="form__input" id="trip-name" name="name" maxlength="120" required value="<?= e($trip['name']) ?>">
            </div>
            <div class="form__pair">
                <div class="form__field">
                    <label class="form__label" for="trip-date">Kdy projeto</label>
                    <input class="form__input" id="trip-date" name="ridden_at" type="date" max="<?= date('Y-m-d') ?>" value="<?= e($trip['ridden_at']) ?>">
                </div>
                <div class="form__field">
                    <label class="form__label" for="trip-rating">Moje hodnocení</label>
                    <select class="form__input" id="trip-rating" name="rating">
                        <option value="0">bez hodnocení</option>
                        <?php foreach ([5 => 'parádní', 4 => 'dobrá', 3 => 'ujde', 2 => 'slabší', 1 => 'už nikdy'] as $v => $label): ?>
                        <option value="<?= $v ?>"<?= $trip['rating'] === $v ? ' selected' : '' ?>><?= str_repeat('★', $v) ?> <?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form__field">
                <label class="form__label" for="trip-notes">Poznámky (jen pro tebe)</label>
                <textarea class="form__input" id="trip-notes" name="notes" rows="4" maxlength="5000"><?= e($trip['notes']) ?></textarea>
            </div>
            <button class="btn btn--accent" type="submit" name="akce" value="ulozit">Uložit zápis</button>
        </form>
    </section>

    <section class="page__section" aria-labelledby="public-title">
        <h2 id="public-title" class="page__subtitle">Hitparáda</h2>
        <form class="form card" method="post" action="<?= e($page) ?>">
            <?= csrf_field() ?>
            <?php if ($trip['is_public']): ?>
            <p>Trasa je v <a href="<?= e(url('/hitparada')) ?>">hitparádě</a> a líbí se <?= $trip['votes'] ?> lidem.</p>
            <button class="btn btn--outline btn--small" type="submit" name="akce" value="zverejnit">Vyřadit z hitparády</button>
            <?php else: ?>
            <p>Líbila se ti? Ukaž ji ostatním a nech je hlasovat. <strong>Uvidí celou trasu i s místem startu</strong> a tvoji přezdívku (<?= e($user['name']) ?>). Pokud startuješ z domova, radši trasu naplánuj znovu z jiného místa.</p>
            <button class="btn btn--dark btn--small" type="submit" name="akce" value="zverejnit"><?= icon('trophy') ?>Dát do hitparády</button>
            <?php endif; ?>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($profile):
        $eles = array_column($profile, 1);
        [$lo, $hi, $maxKm] = [min($eles), max($eles), end($profile)[0] ?: 1];
        $line = implode(' ', array_map(static fn (array $p): string => sprintf('%.1F,%.1F', $p[0] / $maxKm * 300, 90 - ($p[1] - $lo) / max(50, $hi - $lo) * 80), $profile));
    ?>
    <section class="page__section" aria-labelledby="profile-title">
        <h2 id="profile-title" class="page__subtitle">Výškový profil</h2>
        <div class="profile"><svg viewBox="0 0 300 90" preserveAspectRatio="none" role="img" aria-label="Výškový profil od <?= $lo ?> do <?= $hi ?> metrů"><polygon class="profile__area" points="0,90 <?= $line ?> 300,90"/><polyline class="profile__line" points="<?= $line ?>"/></svg>
            <div class="profile__legend"><span>nejníž <?= $lo ?> m</span><span>nejvýš <?= $hi ?> m</span></div></div>
    </section>
    <?php endif; ?>

    <?php if (!empty($d['stretches'])): ?>
    <section class="page__section" aria-labelledby="stretches-title">
        <h2 id="stretches-title" class="page__subtitle">Zábavné úseky na trase</h2>
        <ul class="detail__stretches">
            <?php foreach ($d['stretches'] as $s): ?><li><?= e($s['name'] ?: 'bez názvu') ?><span><?= $fmtKm((float) $s['km']) ?> · <?= round((float) $s['score']) ?>/100</span></li><?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <?php if ($pois): ?>
    <section class="page__section" aria-labelledby="pois-title">
        <h2 id="pois-title" class="page__subtitle">Zajímavá místa po cestě</h2>
        <?php if (!$user): ?><p class="detail__note">Navštívená místa můžou hodnotit <a href="<?= e(url('/co-prinese-registrace')) ?>">přihlášení</a>.</p><?php endif; ?>
        <ul class="place-list">
            <?php foreach (array_slice($pois, 0, 15) as $p): $osm = $p['osm_id'] ?? null; ?>
            <li class="place-list__item">
                <div><b><?= e($p['name'] ?: $p['label']) ?></b>
                    <span class="place-list__meta"><?= e($p['label']) ?><?= $p['ele'] ? ' · ' . $p['ele'] . ' m n. m.' : '' ?> · <?= $p['offset_m'] < 300 ? 'přímo na trase' : 'kousek vedle, ' . $fmtKm($p['offset_m'] / 1000) ?></span></div>
                <?php if ($osm): ?><div class="stars" data-stars="<?= e($osm) ?>" data-summary="<?= e((string) json_encode($ratings[$osm] ?? null)) ?>" data-name="<?= e($p['name'] ?: $p['label']) ?>"></div><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <?php if ($isMine): ?>
    <details class="danger">
        <summary>Smazat trasu</summary>
        <form method="post" action="<?= e($page) ?>"><?= csrf_field() ?>
            <p>Smaže se i se zápisem a hlasy a přestane fungovat odkaz, který jsi někomu poslal(a).</p>
            <button class="btn btn--outline btn--small" name="akce" value="smazat">Opravdu smazat</button>
        </form>
    </details>
    <?php else: ?>
    <aside class="cta">
        <h2 class="cta__title">Naplánuj si vlastní</h2>
        <p>Zadej start a kolik máš času. Moto Trips najde silnice, které baví.</p>
        <a class="btn btn--accent" href="<?= e(url('/')) ?>">Otevřít plánovač</a>
    </aside>
    <?php endif; ?>
</main>
