<?php
/** @var array $trips @var string $sort */
use App\Services\Data\RouteRepository;
$layout = 'layouts.app';
$bodyClass = 'page';
$description = 'Nejlepší trasy na motorku, které vygenerovali a zveřejnili uživatelé Moto Trips. Seřazené podle oblíbenosti a skóre zábavy, ke stažení v GPX.';
$jsonLd = ['@type' => 'CollectionPage', 'name' => 'Hitparáda tras na motorku', 'url' => absolute_url('/hitparada'), 'inLanguage' => 'cs', 'description' => $description];
if ($trips) {
    $jsonLd['mainEntity'] = ['@type' => 'ItemList', 'itemListElement' => array_map(static fn (array $t, int $i): array => [
        '@type' => 'ListItem', 'position' => $i + 1, 'name' => $t['name'], 'url' => absolute_url('/trasa/' . $t['share_token']),
    ], $trips, array_keys($trips))];
}
?>
<main id="main" class="page__main">
    <p class="page__kicker">Od motorkářů pro motorkáře</p>
    <h1 class="page__title">Hitparáda tras</h1>
    <p class="page__lead">Trasy, které uživatelé Moto Trips vygenerovali a zveřejnili. Hlasem „líbí se mi“ rozhoduješ o pořadí.</p>
    <nav class="tabs" aria-label="Řazení">
        <?php foreach (RouteRepository::SORTS as $key => $label): ?>
        <a class="tabs__item" href="<?= e(url('/hitparada') . ($key === 'oblibene' ? '' : '?razeni=' . $key)) ?>"<?= $key === $sort ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$trips): ?>
    <div class="empty">
        <p>Zatím je tu prázdno. Vygeneruj trasu, ulož si ji a na její stránce ji dej do hitparády jako první.</p>
        <a class="btn btn--accent" href="<?= e(url('/')) ?>">Naplánovat výlet</a>
    </div>
    <?php else: ?>
    <ol class="trip-list">
        <?php foreach ($trips as $i => $t): ?>
        <li class="trip-card">
            <span class="trip-card__rank" aria-hidden="true"><?= $i + 1 ?></span>
            <?= \App\Core\View::partial('partials.trip-thumb', ['geometry' => $t['geometry']]) ?>
            <div class="trip-card__body">
                <h2 class="trip-card__title"><a href="<?= e(url('/trasa/' . $t['share_token'])) ?>"><?= e($t['name']) ?></a></h2>
                <?= \App\Core\View::partial('partials.trip-facts', ['trip' => $t]) ?>
                <p class="trip-card__meta"><?= e($t['author'] ?: 'bez jména') ?> · <?= date('j. n. Y', strtotime($t['published_at'])) ?> · <?= icon('heart') ?> <?= $t['votes'] ?><span class="u-visually-hidden"> hlasů</span></p>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</main>
