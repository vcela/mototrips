<?php $layout = 'layouts.app'; $bodyClass = 'page-login'; $canonical = '/prihlaseni'; ?>
<main id="main" class="login">
    <section class="login__card" aria-labelledby="login-title">
        <p class="login__kicker">Zatáčky · kopce · výhledy</p>
        <h1 id="login-title" class="login__title">Kam se dnes <em>svezeme?</em></h1>
        <p class="login__hand">plánovač výletů na motorce</p>
        <?php if (!empty($error)): ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <form class="form" method="post" action="<?= e(url('/prihlaseni')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form__field">
                <label class="form__label" for="email">E-mail</label>
                <input class="form__input" id="email" name="email" type="email" autocomplete="username" required value="<?= e($email ?? '') ?>">
            </div>
            <div class="form__field">
                <label class="form__label" for="password">Heslo</label>
                <input class="form__input" id="password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <label class="form__check">
                <input type="checkbox" name="remember" value="1" checked>
                <span>Zůstat přihlášen 30 dní</span>
            </label>
            <button class="btn btn--accent btn--block" type="submit">Přihlásit se</button>
        </form>
        <p class="login__text"><a href="<?= e(url('/zapomenute-heslo')) ?>">Zapomenuté heslo</a> · Nemáš účet? <a href="<?= e(url('/registrace')) ?>">Založ si ho</a></p>
    </section>
</main>
