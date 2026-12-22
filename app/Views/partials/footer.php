<?php
/** @var string|null $variant panel = light footer at the end of the planner panel */
$panel = ($variant ?? '') === 'panel';
?>
<footer class="site-footer<?= $panel ? ' site-footer--panel' : '' ?>">
    <div class="site-footer__inner">
        <nav class="site-footer__links" aria-label="Patička">
            <a href="<?= e(url('/hitparada')) ?>">Hitparáda tras</a>
            <a href="<?= e(url('/co-prinese-registrace')) ?>">Co přinese registrace</a>
            <a href="<?= e(url('/napoveda')) ?>">Nápověda</a>
            <a href="<?= e(url('/soukromi')) ?>">Soukromí</a>
            <a href="https://www.andyhocestopisy.cz/">Andyho cestopisy</a>
        </nav>
        <div class="site-footer__share">
            <p class="site-footer__label">Řekni o Moto Trips dál</p>
            <?= \App\Core\View::partial('partials.share', ['shareUrl' => absolute_url('/'), 'shareText' => 'Moto Trips: plánovač výletů na motorce se zatáčkami a výhledy']) ?>
        </div>
        <div class="site-footer__bottom">
            <span>© <?= date('Y') ?> Ondřej Huk</span>
            <a class="ct-credit" href="https://czech-this.com/" target="_blank" rel="noopener" data-ct-credit>
              <span data-ct-text>Vytvořeno v</span> <b>Czech Th!s</b>
              <svg class="ct-tuk" viewBox="4 12 116 60" aria-hidden="true" focusable="false"><g transform="translate(56 34) rotate(-4)"><polygon class="ts3" points="0,0 -14,-4 -30,5"/><polygon class="ts2" points="0,0 -30,5 -18,11"/><polygon class="ts1" points="0,0 -18,11 8,3"/></g><polygon class="ts2" points="36,46 40,55 6,62"/><polygon class="ts3" points="36,46 6,62 9,53"/><polygon class="tx1" points="40,55 47,60 52,55"/><path class="tleg" d="M60 58 L59 70 M55 70 L63 70 M66 58 L67 70 M63 70 L70 70"/><polygon class="ts3" points="70,27 76,30 74,44"/><polygon class="ts5" points="36,46 52,31 52,58"/><polygon class="ts6" points="52,31 64,30 52,58"/><polygon class="ts4" points="64,30 72,30 74,44"/><polygon class="ts3" points="64,30 74,44 52,58"/><polygon class="ts2" points="74,44 69,62 52,58"/><polygon class="ts1" points="36,46 52,58 40,55"/><polygon class="tp2" points="74,30 83,33 82,43"/><polygon class="tp1" points="74,30 82,43 74,45"/><polygon class="ts1" points="74,45 82,43 69,62"/><g transform="translate(60 37) rotate(-6)"><polygon class="ts6" points="0,0 -14,-4 -32,6"/><polygon class="ts4" points="0,0 -32,6 -20,12"/><polygon class="ts3" points="0,0 -20,12 -6,10"/><polygon class="ts2" points="0,0 -6,10 10,3"/></g><polygon class="ts5" points="68,24 78,15 77,30"/><polygon class="ts6" points="78,15 87,19 77,30"/><polygon class="ts4" points="87,19 87,30 77,30"/><polygon class="ts3" points="68,24 77,30 71,33"/><polygon class="tp3" points="77,30 87,30 84,36"/><polygon class="tp2" points="77,30 84,36 75,35"/><polygon class="ta4" points="86,19 100,19 97,28"/><polygon class="ta5" points="100,19 109,26 97,28"/><polygon class="ta3" points="86,19 97,28 87,32"/><polygon class="ta2" points="87,32 97,28 99,36"/><polygon class="ta3" points="97,28 109,26 108,36"/><polygon class="ta1" points="97,28 108,36 99,36"/><polygon class="tx2" points="109,26 118,38 108,36"/><path class="tcrease" d="M88 29 Q103 31 117 37.5"/><polygon class="teye" points="79,21 83,20 85,23 83,26 79,25"/><polygon class="tpupil" points="81,21.6 83.2,21.8 83.4,23.8 81.4,24.2"/></svg>
              <span class="ct-bub" aria-hidden="true"></span>
            </a>
        </div>
    </div>
</footer>
