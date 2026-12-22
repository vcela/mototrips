<?php $layout = 'layouts.app'; $bodyClass = 'page-login'; ?>
<main id="main" class="login">
    <section class="login__card" aria-labelledby="login-title">
        <p class="login__kicker">Účet zdarma</p>
        <h1 id="login-title" class="login__title">Ulož si <em>svoje trasy</em></h1>
        <p class="login__text">Trasy, deník jízd, další návrhy a zapamatované nastavení. <a href="<?= e(url('/co-prinese-registrace')) ?>">Co všechno účet umí</a></p>
        <?php if ($error): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <form class="form" method="post" action="<?= e(url('/registrace')) ?>">
            <?= csrf_field() ?>
            <div class="form__field">
                <label class="form__label" for="name">Přezdívka</label>
                <input class="form__input" id="name" name="name" autocomplete="nickname" maxlength="40" required value="<?= e($name) ?>" aria-describedby="name-help">
                <p class="form__help" id="name-help">Uvidí ji ostatní u tras, které dáš do hitparády.</p>
            </div>
            <div class="form__field">
                <label class="form__label" for="email">E-mail</label>
                <input class="form__input" id="email" name="email" type="email" autocomplete="email" maxlength="190" required value="<?= e($email) ?>">
            </div>
            <div class="form__field">
                <label class="form__label" for="password">Heslo</label>
                <input class="form__input" id="password" name="password" type="password" autocomplete="new-password" minlength="10" required aria-describedby="password-help">
                <p class="form__help" id="password-help">Aspoň 10 znaků.</p>
            </div>
            <div class="form__trap" aria-hidden="true">
                <label for="web">Tohle pole nech prázdné</label>
                <input id="web" name="web" tabindex="-1" autocomplete="off">
            </div>
            <button class="btn btn--accent btn--block" type="submit">Založit účet</button>
            <p class="form__help">Jak s údaji zacházím, popisuje stránka <a href="<?= e(url('/soukromi')) ?>">Soukromí</a>.</p>
        </form>
        <p class="login__text">Už účet máš? <a href="<?= e(url('/prihlaseni')) ?>">Přihlas se</a></p>
    </section>
</main>
