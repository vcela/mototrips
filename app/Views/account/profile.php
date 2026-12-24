<?php
/** @var array $user @var array $totals @var array $rated @var array|null $settings */
$layout = 'layouts.app';
$bodyClass = 'page';
$n = static fn (int $v): string => number_format($v, 0, ',', "\u{00A0}");
$action = e(url('/profil'));
?>
<main id="main" class="page__main">
    <p class="page__kicker">Profil</p>
    <h1 class="page__title"><?= e($user['name'] ?: 'Můj profil') ?></h1>
    <?php if ($user['bike'] ?? ''): ?><p class="page__hand"><?= e($user['bike']) ?></p><?php endif; ?>

    <?php if (!$user['verified']): ?>
    <form class="alert alert--info alert--row" method="post" action="<?= e(url('/overit-email')) ?>">
        <?= csrf_field() ?>
        <p>Potvrď svůj e-mail odkazem, který jsem ti poslal na <strong><?= e($user['email']) ?></strong>. Bez toho nejde hodnotit místa, hlasovat a dávat trasy do hitparády.</p>
        <button class="btn btn--dark btn--small" type="submit">Poslat znovu</button>
    </form>
    <?php endif; ?>

    <ul class="tiles">
        <li class="tiles__item"><b><?= $n($totals['saved']) ?></b> uložených tras</li>
        <li class="tiles__item"><b><?= $n($totals['ridden']) ?></b> projetých</li>
        <li class="tiles__item"><b><?= $n($totals['km']) ?> km</b> najeto</li>
        <li class="tiles__item"><b><?= $n($totals['ascent']) ?> m</b> nastoupáno</li>
    </ul>
    <p class="page__actions"><a class="btn btn--accent" href="<?= e(url('/moje-trasy')) ?>">Moje trasy</a> <a class="btn btn--outline" href="<?= e(url('/')) ?>">Naplánovat výlet</a></p>

    <section class="page__section" aria-labelledby="me-title">
        <h2 id="me-title" class="page__subtitle">O mně</h2>
        <form class="form card" method="post" action="<?= $action ?>">
            <?= csrf_field() ?>
            <div class="form__field">
                <label class="form__label" for="name">Přezdívka</label>
                <input class="form__input" id="name" name="name" maxlength="40" autocomplete="nickname" required value="<?= e($user['name']) ?>" aria-describedby="name-help">
                <p class="form__help" id="name-help">Ostatní ji uvidí jen u tras v hitparádě.</p>
            </div>
            <div class="form__field">
                <label class="form__label" for="bike">Motorka</label>
                <input class="form__input" id="bike" name="bike" maxlength="80" value="<?= e($user['bike'] ?? '') ?>" placeholder="Na čem jezdíš?">
            </div>
            <button class="btn btn--dark" type="submit" name="akce" value="udaje">Uložit</button>
        </form>
    </section>

    <section class="page__section" aria-labelledby="settings-title">
        <h2 id="settings-title" class="page__subtitle">Nastavení plánovače</h2>
        <div class="card">
            <?php if ($settings): ?>
            <dl class="facts">
                <dt>Typ výletu</dt><dd><?= ($settings['mode'] ?? '') === 'a2b' ? 'Z A do B' : 'Okruh' ?></dd>
                <dt>Start</dt><dd><?= e(($settings['start']['label'] ?? '') ?: 'místo na mapě') ?></dd>
                <dt>Délka</dt><dd><?= e(str_replace('.', ',', (string) ($settings['target_value'] ?? ''))) ?> <?= ($settings['target_type'] ?? '') === 'km' ? 'km' : 'h' ?></dd>
                <dt>Co tě baví</dt><dd>zatáčky <?= (int) ($settings['prefs']['curves'] ?? 0) ?>, kopce <?= (int) ($settings['prefs']['hills'] ?? 0) ?>, výhledy <?= (int) ($settings['prefs']['views'] ?? 0) ?> ze 100</dd>
            </dl>
            <p class="form__help">Zapamatuje se vždycky to, co jsi použil(a) naposledy.</p>
            <form data-forget-plan method="post" action="<?= $action ?>"><?= csrf_field() ?><button class="btn btn--outline btn--small" name="akce" value="nastaveni">Zapomenout nastavení</button></form>
            <?php else: ?>
            <p>Zatím nic. Jakmile vygeneruješ trasu, plánovač si zapamatuje start, délku i to, co tě baví.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="page__section" aria-labelledby="rated-title">
        <h2 id="rated-title" class="page__subtitle">Místa, která jsem hodnotil(a)</h2>
        <?php if ($rated): ?>
        <ul class="place-list">
            <?php foreach ($rated as $p): ?>
            <li class="place-list__item"><div><b><?= e($p['name'] ?: $p['label']) ?></b><span class="place-list__meta"><?= e($p['label']) ?></span></div>
                <div class="stars" data-stars="<?= e($p['osm_id']) ?>" data-summary="<?= e((string) json_encode(['avg' => null, 'count' => 0, 'mine' => $p['rating']])) ?>" data-name="<?= e($p['name'] ?: $p['label']) ?>"></div></li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <p>Zatím žádné. Hvězdičky dáš na stránce trasy nebo v bublině místa na mapě.</p>
        <?php endif; ?>
    </section>

    <section class="page__section" aria-labelledby="password-title">
        <h2 id="password-title" class="page__subtitle">Změna hesla</h2>
        <form class="form card" method="post" action="<?= $action ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="username" value="<?= e($user['email']) ?>" autocomplete="username">
            <div class="form__pair">
                <div class="form__field">
                    <label class="form__label" for="current">Současné heslo</label>
                    <input class="form__input" id="current" name="current" type="password" autocomplete="current-password" required>
                </div>
                <div class="form__field">
                    <label class="form__label" for="password">Nové heslo (aspoň 10 znaků)</label>
                    <input class="form__input" id="password" name="password" type="password" autocomplete="new-password" minlength="10" required>
                </div>
            </div>
            <button class="btn btn--dark" type="submit" name="akce" value="heslo">Změnit heslo</button>
        </form>
    </section>

    <?php if ($user['role'] !== 'owner'): ?>
    <details class="danger">
        <summary>Smazat účet</summary>
        <form class="form" data-forget-plan method="post" action="<?= $action ?>">
            <?= csrf_field() ?>
            <p>Smaže se hned a natrvalo: účet, uložené trasy, zápisy, hodnocení i hlasy.</p>
            <div class="form__field">
                <label class="form__label" for="current-delete">Heslo pro potvrzení</label>
                <input class="form__input" id="current-delete" name="current" type="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn--outline btn--small" name="akce" value="smazat">Smazat účet</button>
        </form>
    </details>
    <?php endif; ?>
</main>
