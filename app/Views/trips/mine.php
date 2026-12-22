<?php
/** @var array $trips @var array $totals @var string $filter @var array $user */
$layout = 'layouts.app';
$bodyClass = 'page';
$tabs = ['vse' => 'Všechny', 'neprojete' => 'Čekají na projetí', 'projete' => 'Projeté'];
$n = static fn (int $v): string => number_format($v, 0, ',', "\u{00A0}");
?>
<main id="main" class="page__main">
    <p class="page__kicker">Deník jízd</p>
    <h1 class="page__title">Moje trasy</h1>
    <ul class="tiles">
        <li class="tiles__item"><b><?= $n($totals['saved']) ?></b> uložených tras</li>
        <li class="tiles__item"><b><?= $n($totals['ridden']) ?></b> projetých</li>
        <li class="tiles__item"><b><?= $n($totals['km']) ?> km</b> najeto</li>
        <li class="tiles__item"><b><?= $n($totals['ascent']) ?> m</b> nastoupáno</li>
    </ul>
    <nav class="tabs" aria-label="Filtr tras">
        <?php foreach ($tabs as $key => $label): ?>
        <a class="tabs__item" href="<?= e(url('/moje-trasy') . ($key === 'vse' ? '' : '?stav=' . $key)) ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$trips): ?>
    <div class="empty">
        <p><?= $filter === 'projete' ? 'Zatím nemáš odškrtnutou žádnou trasu. Až nějakou projedeš, zaškrtni u ní „Projeto“.' : ($filter === 'neprojete' ? 'Všechno máš projeté. Čas na další výlet!' : 'Zatím tu nic není. Vygeneruj si trasu a ulož ji.') ?></p>
        <a class="btn btn--accent" href="<?= e(url('/')) ?>">Naplánovat výlet</a>
    </div>
    <?php else: ?>
    <ul class="trip-list">
        <?php foreach ($trips as $t): $href = url('/trasa/' . $t['share_token']); ?>
        <li class="trip-card<?= $t['ridden_at'] ? ' trip-card--ridden' : '' ?>">
            <?= \App\Core\View::partial('partials.trip-thumb', ['geometry' => $t['geometry']]) ?>
            <div class="trip-card__body">
                <h2 class="trip-card__title"><a href="<?= e($href) ?>"><?= e($t['name']) ?></a></h2>
                <?= \App\Core\View::partial('partials.trip-facts', ['trip' => $t]) ?>
                <p class="trip-card__meta">
                    <?= $t['ridden_at'] ? 'projeto ' . date('j. n. Y', strtotime($t['ridden_at'])) : 'uloženo ' . date('j. n. Y', strtotime($t['created_at'])) ?>
                    <?php if ($t['rating']): ?> · <?= str_repeat('★', $t['rating']) ?><span class="u-visually-hidden"> <?= $t['rating'] ?> z 5 hvězd</span><?php endif; ?>
                    <?php if ($t['is_public']): ?> · v hitparádě, hlasů: <?= $t['votes'] ?><?php endif; ?>
                </p>
            </div>
            <form class="trip-card__action" method="post" action="<?= e($href) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="zpet" value="<?= e($filter) ?>">
                <button class="tick" type="submit" name="akce" value="projeto" aria-pressed="<?= $t['ridden_at'] ? 'true' : 'false' ?>"><span class="tick__box"><?= icon('check') ?></span>Projeto<span class="u-visually-hidden">: <?= e($t['name']) ?></span></button>
            </form>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</main>
