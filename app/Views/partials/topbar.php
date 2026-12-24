<?php
/** @var array|null $user */
$path = (new \App\Core\Request())->path;
$link = static fn (string $to, string $label, string $cls = ''): string => '<a class="topbar__link' . $cls . '" href="' . e(url($to)) . '"' . ($path === $to ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
?>
<header class="topbar" data-topbar>
    <a class="topbar__brand" href="<?= e(url('/')) ?>" aria-label="Moto Trips, plánovač">
        <img class="topbar__mark" src="<?= e(asset('img/favicon.svg')) ?>" alt="" width="34" height="34">
        <span class="topbar__name">Moto&nbsp;Trips</span>
        <span class="topbar__by">by Andyho cestopisy</span>
    </a>
    <a class="topbar__account" href="<?= e(url($user ? '/moje-trasy' : '/prihlaseni')) ?>"><?= icon('user') ?><span class="u-visually-hidden"><?= $user ? 'Moje trasy' : 'Přihlásit' ?></span></a>
    <button class="topbar__toggle" type="button" aria-expanded="false" aria-controls="topbar-nav" data-menu-toggle><?= icon('menu') ?><span class="u-visually-hidden">Menu</span></button>
    <nav class="topbar__nav" id="topbar-nav" aria-label="Hlavní">
        <?= $link('/', 'Plánovač', ' topbar__link--cta') ?>
        <?= $link('/hitparada', 'Hitparáda') ?>
        <?= $link('/napoveda', 'Nápověda') ?>
        <a class="topbar__link" href="https://www.andyhocestopisy.cz/">Cestopisy</a>
        <?php if ($user): ?>
        <?= $link('/moje-trasy', 'Moje trasy') ?>
        <?= $link('/profil', 'Profil') ?>
        <?php if ($user['role'] === 'owner'): ?>
        <?= $link('/statistiky', 'Statistiky') ?>
        <?= $link('/sprava', 'Správa') ?>
        <?php endif; ?>
        <form class="topbar__logout" data-forget-plan method="post" action="<?= e(url('/odhlaseni')) ?>">
            <?= csrf_field() ?>
            <button class="topbar__link topbar__link--button" type="submit">Odhlásit</button>
        </form>
        <?php else: ?>
        <?= $link('/prihlaseni', 'Přihlásit') ?>
        <a class="topbar__link topbar__link--outline" href="<?= e(url('/co-prinese-registrace')) ?>">Registrace</a>
        <?php endif; ?>
    </nav>
</header>
