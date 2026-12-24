<?php /** @var list<string> $pending @var int $segments @var ?int $dataFile @var array<string,bool> $checks */ $layout = 'layouts.app'; $bodyClass = 'page'; ?>
<main id="main" class="page__main">
    <p class="page__kicker">Jen pro správce</p>
    <h1 class="page__title">Správa</h1>
    <section class="page__section" aria-labelledby="db-title">
        <h2 id="db-title" class="page__subtitle">Databáze</h2>
        <form class="card form" method="post" action="<?= e(url('/sprava')) ?>">
            <?= csrf_field() ?>
            <?php if ($pending): ?>
            <p>Po nahrání nové verze je potřeba databázi aktualizovat. Čeká: <code><?= e(implode(', ', $pending)) ?></code></p>
            <button class="btn btn--accent" type="submit">Aktualizovat databázi</button>
            <?php else: ?>
            <p>Databáze je aktuální.</p>
            <?php endif; ?>
        </form>
    </section>
    <section class="page__section" aria-labelledby="data-title">
        <h2 id="data-title" class="page__subtitle">Data silnic a míst</h2>
        <form class="card form" method="post" action="<?= e(url('/sprava/data')) ?>">
            <?= csrf_field() ?>
            <p>V databázi je teď <?= e(number_format($segments, 0, ',', ' ')) ?> zábavných úseků.</p>
            <?php if ($dataFile !== null): ?>
            <p>Připravený soubor <code>mototrips-data.sql.gz</code> z <?= e(date('j. n. Y H:i', $dataFile)) ?>. Import nahradí silnice a místa, účty a uložené trasy nechá být. Může trvat i pár minut.</p>
            <button class="btn btn--accent" type="submit">Naimportovat data</button>
            <?php else: ?>
            <p>Nová data nahraj přes FTP do <code>storage/dataset/mototrips-data.sql.gz</code> a obnov stránku.</p>
            <?php endif; ?>
        </form>
    </section>
    <section class="page__section" aria-labelledby="checks-title">
        <h2 id="checks-title" class="page__subtitle">Kontrola serveru</h2>
        <ul class="checks">
            <?php foreach ($checks as $label => $ok): ?>
            <li class="checks__item checks__item--<?= $ok ? 'ok' : 'no' ?>"><?= icon($ok ? 'check' : 'close') ?><span><?= e($label) ?></span><b><?= $ok ? 'v pořádku' : 'chybí' ?></b></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <p class="page__actions"><a class="btn btn--dark" href="<?= e(url('/statistiky')) ?>">Statistiky</a></p>
</main>
