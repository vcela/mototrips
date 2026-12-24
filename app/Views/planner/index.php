<?php
$layout = 'layouts.app';
$bodyClass = 'page-planner';
$styles = [asset('vendor/leaflet/leaflet.css')];
$scripts = ['vendor/leaflet/leaflet.js', 'js/app.js'];
$needsCsrf = true;
$footer = false; // it is at the end of the panel, the page itself does not scroll
$jsonLd = [
    '@type'               => 'WebApplication',
    'name'                => 'Moto Trips',
    'url'                 => absolute_url('/'),
    'applicationCategory' => 'TravelApplication',
    'operatingSystem'     => 'Web',
    'inLanguage'          => 'cs',
    'description'         => 'Plánovač zábavných výletů na motorce: okruhy i trasy z A do B podle času nebo kilometrů, se zatáčkami, kopci a výhledy.',
    'image'               => absolute_url('assets/img/share-1200x630.png'),
    'offers'              => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'CZK'],
    'author'              => ['@type' => 'Person', 'name' => 'Ondřej Huk', 'url' => 'https://www.andyhocestopisy.cz/'],
    'isPartOf'            => ['@type' => 'WebSite', 'name' => 'Andyho cestopisy', 'url' => 'https://www.andyhocestopisy.cz/'],
];
?>
<main id="main" class="planner"
      data-base="<?= e(url('/')) ?>"
      data-settings="<?= e($settings ? (string) json_encode($settings, JSON_UNESCAPED_UNICODE) : '') ?>"
      data-saved-trips="<?= e((string) json_encode($savedTrips, JSON_FORCE_OBJECT | JSON_UNESCAPED_SLASHES)) ?>"
      data-mapy-key="<?= e($mapyKey) ?>"
      data-avg-kmh="<?= e((string) $avgKmh) ?>">
    <div class="planner__map" id="map" role="region" aria-label="Mapa"></div>

    <div class="map-layers" role="group" aria-label="Vrstvy mapy">
        <label class="map-layers__item"><input type="checkbox" id="layer-roads" checked> <span>Zábavné silnice</span></label>
        <label class="map-layers__item"><input type="checkbox" id="layer-pois"> <span>Zajímavá místa</span></label>
        <div class="map-layers__legend" aria-hidden="true">
            <span class="map-layers__swatch map-layers__swatch--low"></span>
            <span class="map-layers__swatch map-layers__swatch--mid"></span>
            <span class="map-layers__swatch map-layers__swatch--high"></span>
            <span class="map-layers__legend-label">víc zatáček</span>
        </div>
    </div>

    <aside class="panel" id="panel" aria-label="Plánování výletu">
        <button class="panel__handle" type="button" aria-expanded="true" aria-controls="panel-body">
            <span class="panel__grip" aria-hidden="true"></span>
            <span class="u-visually-hidden">Sbalit nebo rozbalit panel</span>
        </button>
        <div class="panel__body" id="panel-body">
            <div class="panel__intro">
                <h1 class="panel__title">Plánovač výletů na motorce</h1>
                <p>Okruh nebo trasa z A do B po silnicích se zatáčkami, kopci a výhledy.</p>
            </div>
            <?php if (!$hasOrs || $segments === 0): ?>
            <div class="alert alert--info">
                <?php if (!$hasOrs): ?><p>Chybí API klíč openrouteservice v <code>.env</code>, generování zatím nepoběží.</p><?php endif; ?>
                <?php if ($segments === 0): ?><p>Databáze zábavných silnic je prázdná. Je potřeba nahrát data (viz DEPLOY.md).</p><?php endif; ?>
            </div>
            <?php endif; ?>

            <form class="trip-form" id="trip-form" novalidate>
                <fieldset class="segmented">
                    <legend class="segmented__legend">Typ výletu</legend>
                    <label class="segmented__option"><input type="radio" name="mode" value="loop" checked><span><?= icon('loop') ?>Okruh</span></label>
                    <label class="segmented__option"><input type="radio" name="mode" value="a2b"><span><?= icon('ab') ?>Z A do B</span></label>
                </fieldset>

                <div class="place-field" data-role="start">
                    <label class="form__label" for="start-input">Start</label>
                    <div class="place-field__row">
                        <input class="form__input place-field__input" id="start-input" type="search" autocomplete="off"
                               placeholder="Obec, adresa… nebo klikni do mapy" aria-autocomplete="list" aria-controls="start-results" aria-expanded="false" role="combobox">
                        <button class="icon-btn" type="button" data-action="locate" title="Moje poloha"><?= icon('locate') ?><span class="u-visually-hidden">Použít moji polohu</span></button>
                    </div>
                    <ul class="place-field__results" id="start-results" role="listbox" hidden></ul>
                </div>

                <div class="place-field" data-role="end" hidden>
                    <label class="form__label" for="end-input">Cíl</label>
                    <div class="place-field__row">
                        <input class="form__input place-field__input" id="end-input" type="search" autocomplete="off"
                               placeholder="Kam to bude?" aria-autocomplete="list" aria-controls="end-results" aria-expanded="false" role="combobox">
                    </div>
                    <ul class="place-field__results" id="end-results" role="listbox" hidden></ul>
                </div>

                <fieldset class="target">
                    <legend class="form__label">Jak dlouho?</legend>
                    <div class="segmented segmented--small">
                        <label class="segmented__option"><input type="radio" name="target_type" value="time" checked><span><?= icon('clock') ?>Čas</span></label>
                        <label class="segmented__option"><input type="radio" name="target_type" value="km"><span><?= icon('road') ?>Kilometry</span></label>
                    </div>
                    <div class="range">
                        <input class="range__input" id="target" type="range" min="1" max="8" step="0.5" value="3" aria-label="Délka výletu" aria-describedby="target-out">
                        <output class="range__out" id="target-out" for="target">3 h</output>
                    </div>
                    <p class="target__hint" id="target-hint"></p>
                </fieldset>

                <fieldset class="prefs">
                    <legend class="form__label">Co tě baví?</legend>
                    <?php foreach (['curves' => 'Zatáčky', 'hills' => 'Kopce', 'views' => 'Výhledy a místa'] as $key => $label): ?>
                    <div class="prefs__row">
                        <label class="prefs__label" for="pref-<?= $key ?>"><?= e($label) ?></label>
                        <input class="range__input" id="pref-<?= $key ?>" name="pref-<?= $key ?>" type="range" min="0" max="100" step="5" value="<?= $key === 'curves' ? 80 : 50 ?>">
                    </div>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset class="avoid">
                    <legend class="form__label">Vyhnout se</legend>
                    <label class="form__check"><input type="checkbox" name="avoid" value="highways" checked><span>Dálnice</span></label>
                    <label class="form__check"><input type="checkbox" name="avoid" value="tollways"><span>Placené úseky</span></label>
                    <label class="form__check"><input type="checkbox" name="avoid" value="ferries" checked><span>Přívozy</span></label>
                </fieldset>

                <button class="btn btn--accent btn--block trip-form__submit" type="submit">
                    <span class="trip-form__label">Vygeneruj výlet</span>
                    <span class="spinner" aria-hidden="true"></span>
                </button>
                <p class="trip-form__status" role="status" aria-live="polite"></p>
            </form>

            <section class="results" id="results" aria-label="Navržené trasy" hidden>
                <h2 class="results__title">Navržené varianty</h2>
                <ol class="results__list" id="results-list"></ol>
                <div class="results__more" id="results-more"></div>
                <details class="results__legend">
                    <summary>Co znamenají pruhy?</summary>
                    <dl>
                        <dt>Zatáčky</dt><dd>kolik trasy vede zatáčkami, ostré se počítají víc</dd>
                        <dt>Kopce</dt><dd>stoupání a klesání na kilometr</dd>
                        <dt>Místa</dt><dd>rozhledny, vyhlídky, hrady a další místa do 1,5 km od trasy</dd>
                        <dt>Klid</dt><dd>trasa nejede tam a zpět po stejné silnici a nevede po rychlých hlavních tazích</dd>
                    </dl>
                    <p>Na místo na mapě nebo v seznamu klikni a můžeš ho přidat do trasy nebo otevřít v Google Maps.</p>
                </details>
            </section>

            <section class="detail" id="detail" aria-label="Vybraná trasa" hidden></section>
            <template id="share-template"><?= \App\Core\View::partial('partials.share', ['shareUrl' => '', 'shareText' => '']) ?></template>
            <?= \App\Core\View::partial('partials.footer', ['variant' => 'panel']) ?>
        </div>
    </aside>
</main>
