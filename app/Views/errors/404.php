<?php $layout = 'layouts.app'; $bodyClass = 'page-error'; ?>
<main id="main" class="error-page">
    <p class="error-page__code">404</p>
    <h1 class="error-page__title">Tahle odbočka nikam nevede.</h1>
    <a class="btn btn--accent" href="<?= e(url('/')) ?>">Zpět na plánovač</a>
</main>
