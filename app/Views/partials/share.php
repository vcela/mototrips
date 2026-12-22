<?php /** @var string $shareUrl @var string $shareText */ ?>
<div class="share" data-share data-url="<?= e($shareUrl) ?>" data-text="<?= e($shareText) ?>">
    <a class="share__btn" data-net="facebook" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($shareUrl) ?>" target="_blank" rel="noopener">Facebook</a>
    <a class="share__btn" data-net="whatsapp" href="https://wa.me/?text=<?= rawurlencode($shareText . ' ' . $shareUrl) ?>" target="_blank" rel="noopener">WhatsApp</a>
    <a class="share__btn" data-net="x" href="https://x.com/intent/post?text=<?= rawurlencode($shareText) ?>&amp;url=<?= rawurlencode($shareUrl) ?>" target="_blank" rel="noopener">X</a>
    <button class="share__btn" type="button" data-net="kopie"><?= icon('copy') ?><span aria-live="polite">Kopírovat odkaz</span></button>
    <button class="share__btn" type="button" data-net="telefon" hidden><?= icon('share') ?>Další…</button>
</div>
