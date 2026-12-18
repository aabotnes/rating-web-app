<?php
/** @var string $theme  a theme key; "system" shows light and dark side by side */
$one = static function (string $key): string {
    $cells = '';
    $bars = [1 => 'rose', 3 => 'teal', 4 => 'sunflower', 8 => 'blue', 10 => 'violet', 12 => 'green'];
    for ($i = 0; $i < 14; $i++) {
        $cls = isset($bars[$i]) ? 'b c-' . $bars[$i] : '';
        $cells .= '<span class="' . $cls . ($i === 9 ? ' t' : '') . '"></span>';
    }
    return '<span class="theme-thumb" data-theme="' . e($key) . '">'
        . '<span class="tt-top"><span class="tt-brand"></span><span class="tt-pill"></span><span class="tt-pill"></span></span>'
        . '<span class="tt-main">'
        . '<span class="tt-card tt-cal"><span class="tt-head">Aa</span><span class="tt-grid">' . $cells . '</span></span>'
        . '<span class="tt-card tt-side"><span class="tt-line"></span><span class="tt-line short"></span><span class="tt-btn"></span></span>'
        . '</span></span>';
};
?>
<?php if ($theme === 'system'): ?>
  <span class="theme-thumb-split" aria-hidden="true"><?= $one('light') ?><?= $one('dark') ?></span>
<?php else: ?>
  <span class="theme-thumb-wrap" aria-hidden="true"><?= $one($theme) ?></span>
<?php endif ?>
