<?php $layout = 'layouts.app'; $bodyClass = 'page-error'; ?>
<main id="main" class="error-page">
    <p class="error-page__code">405</p>
    <h1 class="error-page__title">Sem se takhle jezdit nedá.</h1>
    <a class="btn btn--accent" href="<?= e(url('/')) ?>">Zpět na plánovač</a>
</main>
