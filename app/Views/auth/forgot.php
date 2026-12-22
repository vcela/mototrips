<?php $layout = 'layouts.app'; $bodyClass = 'page-login'; ?>
<main id="main" class="login">
    <section class="login__card" aria-labelledby="login-title">
        <h1 id="login-title" class="login__title">Zapomenuté heslo</h1>
        <?php if ($sent): ?>
        <p class="alert alert--info" role="status">Pokud u nás účet s tímhle e-mailem je, přijde na něj odkaz k nastavení nového hesla. Platí hodinu. Mrkni i do spamu.</p>
        <p class="login__text"><a href="<?= e(url('/prihlaseni')) ?>">Zpátky na přihlášení</a></p>
        <?php else: ?>
        <?php if ($error): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <form class="form" method="post" action="<?= e(url('/zapomenute-heslo')) ?>">
            <?= csrf_field() ?>
            <div class="form__field">
                <label class="form__label" for="email">E-mail</label>
                <input class="form__input" id="email" name="email" type="email" autocomplete="email" required>
            </div>
            <button class="btn btn--accent btn--block" type="submit">Poslat odkaz</button>
        </form>
        <?php endif; ?>
    </section>
</main>
