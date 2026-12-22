<?php
/** @var string $content */
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\Stats\Stats;

$pageTitle = isset($title) ? $title . ' · Moto Trips' : 'Moto Trips';
$description = $description ?? 'Plánovač zábavných výletů na motorce zdarma: okruhy i trasy z A do B podle času nebo kilometrů, se zatáčkami, kopci a výhledy. Export do Google Maps, Waze a GPX.';
$bodyClass = $bodyClass ?? '';
$canonicalUrl = absolute_url($canonical ?? '/');
$shareImage = $shareImage ?? absolute_url('assets/img/share-1200x630.png');
$user = $user ?? null;
$flash = session_status() === PHP_SESSION_ACTIVE ? Session::get('flash') : null;
if ($flash) {
    Session::forget('flash');
}
$footer = $footer ?? true;
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <?php if (empty($index)): ?>
    <meta name="robots" content="noindex">
    <?php else: ?>
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <?php endif; ?>
    <meta name="theme-color" content="#171B20">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="cs_CZ">
    <meta property="og:site_name" content="Moto Trips · Andyho cestopisy">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta property="og:image" content="<?= e($shareImage) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= e($title ?? 'Moto Trips') ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($description) ?>">
    <meta name="twitter:image" content="<?= e($shareImage) ?>">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>">
    <link rel="manifest" href="<?= e(url('site.webmanifest')) ?>">
    <link rel="preload" href="<?= e(url('assets/fonts/montserrat-v31-latin_latin-ext-regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= e(url('assets/fonts/montserrat-alternates-v18-latin_latin-ext-800.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <?php foreach (($styles ?? []) as $href): ?>
    <link rel="stylesheet" href="<?= e($href) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <meta name="czech-this-verify" content="37e01b9ac6522211de7a0aeee5067ab2">
    <?php if (!str_starts_with((new Request())->path, '/nove-heslo/')): // the script reports the full URL, here it holds the password reset token ?>
    <script defer src="https://report.czech-this.com/ctr.js" data-site="kXb69J7lC8Gn"></script>
    <?php endif; ?>
    <?php if (!empty($jsonLd)): ?>
    <script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org'] + $jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
    <?php endif; ?>
</head>
<body class="<?= e($bodyClass) ?>" data-api="<?= e(url('/api')) ?>" data-icons="<?= e(asset('img/icons.svg')) ?>"
      data-user="<?= $user === null ? '' : ($user['verified'] ? 'verified' : 'unverified') ?>"<?php if ($user !== null || !empty($needsCsrf)): ?> data-csrf="<?= e(Csrf::token()) ?>"<?php endif; ?>>
    <a class="skip-link" href="#main">Přeskočit na obsah</a>
    <?= View::partial('partials.topbar', ['user' => $user]) ?>
    <?php if ($flash): ?>
    <div class="flash flash--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
        <p class="flash__text"><?= e($flash['text']) ?></p>
        <button class="flash__close" type="button" data-flash-close aria-label="Zavřít zprávu"><?= icon('close') ?></button>
    </div>
    <?php endif; ?>
    <?= $content ?>
    <?php if ($footer): ?><?= View::partial('partials.footer') ?><?php endif; ?>
    <?php foreach (['js/ui.js', ...($scripts ?? [])] as $src): ?>
    <script src="<?= e(asset($src)) ?>" defer></script>
    <?php endforeach; ?>
    <?= Stats::tag((int) ($httpStatus ?? 200)) ?>
</body>
</html>
