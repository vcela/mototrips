<?php $layout = 'layouts.app'; $bodyClass = 'page-login'; ?>
<main id="main" class="login">
    <section class="login__card" aria-labelledby="login-title">
        <h1 id="login-title" class="login__title">Nové heslo</h1>
        <?php if (!$valid): ?>
        <p class="alert alert--error" role="alert">Odkaz už neplatí. Platí jen hodinu a jen jednou.</p>
        <a class="btn btn--accent btn--block" href="<?= e(url('/zapomenute-heslo')) ?>">Poslat nový odkaz</a>
        <?php else: ?>
        <?php if ($error): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <form class="form" method="post" action="<?= e(url('/nove-heslo/' . $token)) ?>">
            <?= csrf_field() ?>
            <div class="form__field">
                <label class="form__label" for="password">Nové heslo</label>
                <input class="form__input" id="password" name="password" type="password" autocomplete="new-password" minlength="10" required aria-describedby="password-help">
                <p class="form__help" id="password-help">Aspoň 10 znaků.</p>
            </div>
            <button class="btn btn--accent btn--block" type="submit">Nastavit heslo</button>
        </form>
        <?php endif; ?>
    </section>
</main>
