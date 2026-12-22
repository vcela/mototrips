<?php
/** @var array|null $user */
$layout = 'layouts.app';
$bodyClass = 'page';
$description = 'Co získáš s účtem v Moto Trips: ukládání tras, další návrhy, deník projetých cest, hodnocení míst, hitparáda a zapamatované nastavení. Zdarma.';
$benefits = [
    ['bookmark', 'Uložené trasy', 'Vygenerovanou trasu si jedním klikem uložíš a najdeš ji na počítači i v mobilu, včetně GPX a odkazů do navigace.'],
    ['refresh', 'Další návrhy', 'Nelíbí se ti nabídnuté trasy? Necháš si vygenerovat další, které povedou po jiných silnicích.'],
    ['check', 'Deník projetých tras', 'Projeté trasy odškrtneš, přidáš datum, hodnocení a poznámku. Uvidíš, kolik kilometrů a výškových metrů máš za sebou.'],
    ['star', 'Hodnocení míst', 'Rozhlednám, hradům a dalším zastávkám dáš hvězdičky a pomůžeš ostatním vybrat, kde stojí za to zastavit.'],
    ['trophy', 'Hitparáda', 'Povedenou trasu ukážeš ostatním a můžeš hlasovat pro ty nejlepší.'],
    ['clock', 'Tvoje nastavení', 'Plánovač si pamatuje start, délku i to, jestli máš radši zatáčky, kopce nebo výhledy.'],
];
$faq = [
    'Musím se registrovat, abych mohl(a) plánovat?' => 'Ne. Plánovač, export do Google Maps a Waze, GPX i sdílení trasy fungují bez účtu. Bez přihlášení máš na den 30 výpočtů tras a přidání míst, s potvrzeným e-mailem 100.',
    'Kolik účet stojí?' => 'Nic, účet je zdarma.',
    'Co k registraci potřebuju?' => 'Jen e-mail, heslo a přezdívku. Přezdívku uvidí ostatní jen u tras, které sám (sama) dáš do hitparády.',
    'Uvidí někdo moje uložené trasy?' => 'Ne. Trasu uvidí jen ten, komu pošleš její odkaz, a všichni teprve ve chvíli, kdy ji dáš do hitparády. Poznámky, datum a hodnocení trasy vidíš vždycky jen ty.',
    'Je to stejný účet jako na Andyho cestopisech?' => 'Není, Moto Trips má zatím účty vlastní.',
    'Můžu účet smazat?' => 'Ano, kdykoli v profilu. Smaže se hned i s uloženými trasami a hodnocením.',
];
$jsonLd = ['@type' => 'FAQPage', 'inLanguage' => 'cs', 'mainEntity' => array_map(static fn (string $q, string $a): array => [
    '@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
], array_keys($faq), $faq)];
?>
<main id="main" class="page__main">
    <p class="page__kicker">Účet zdarma</p>
    <h1 class="page__title">Co ti přinese <em>registrace</em></h1>
    <p class="page__lead">Plánovat můžeš i bez účtu. S ním ti ale trasy zůstanou a plánovač tě bude znát.</p>
    <?php if (!$user): ?>
    <p class="page__actions"><a class="btn btn--accent" href="<?= e(url('/registrace')) ?>">Založit účet</a> <a class="btn btn--outline" href="<?= e(url('/prihlaseni')) ?>">Už účet mám</a></p>
    <?php else: ?>
    <p class="page__actions"><a class="btn btn--accent" href="<?= e(url('/moje-trasy')) ?>">Moje trasy</a></p>
    <?php endif; ?>
    <ul class="benefits">
        <?php foreach ($benefits as [$ico, $head, $text]): ?>
        <li class="benefits__item"><?= icon($ico, 'benefits__icon') ?><h2 class="benefits__title"><?= e($head) ?></h2><p><?= e($text) ?></p></li>
        <?php endforeach; ?>
    </ul>

    <section class="page__section" aria-labelledby="cmp-title">
        <h2 id="cmp-title" class="page__subtitle">Bez účtu a s účtem</h2>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="cmp-title">
        <table class="table">
            <thead><tr><th scope="col">Funkce</th><th scope="col">Bez účtu</th><th scope="col">S účtem</th></tr></thead>
            <tbody>
                <?php foreach ([
                    ['Plánování okruhů a tras z A do B', '30 výpočtů denně', '100 výpočtů denně'],
                    ['Google Maps, Waze a GPX', 'ano', 'ano'],
                    ['Sdílení trasy odkazem', 'ano', 'ano'],
                    ['Další návrhy po jiných silnicích', 'ne', 'ano'],
                    ['Uložené trasy a deník jízd', 'ne', 'ano'],
                    ['Hodnocení míst, hlasování a hitparáda', 'jen prohlížení', 'ano'],
                    ['Zapamatované nastavení', 'ne', 'ano'],
                ] as [$f, $a, $b]): ?>
                <tr><th scope="row"><?= e($f) ?></th><td><?= e($a) ?></td><td><?= e($b) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="page__section faq" aria-labelledby="faq-title">
        <h2 id="faq-title" class="page__subtitle">Časté otázky</h2>
        <?php foreach ($faq as $q => $a): ?>
        <details class="faq__item"><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
        <?php endforeach; ?>
    </section>
</main>
