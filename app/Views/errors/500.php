<?php $layout = 'layouts.app'; $bodyClass = 'page-error'; ?>
<main id="main" class="error-page">
    <p class="error-page__code">500</p>
    <h1 class="error-page__title">Něco se pokazilo. Zkus to prosím za chvíli znovu.</h1>
    <a class="btn btn--accent" href="<?= e(url('/')) ?>">Zpět na plánovač</a>
</main>
