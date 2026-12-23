<?php
defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$webAssets = $this->getDocument()->getWebAssetManager();
$webAssets->registerAndUseStyle('com_uaflipbook.viewer', 'media/com_uaflipbook/css/flipbook.css');
$webAssets->registerAndUseScript(
    'com_uaflipbook.viewer',
    'media/com_uaflipbook/js/flipbook.js',
    [],
    ['defer' => true, 'type' => 'module']
);
$pdfJson = json_encode(
    $this->pdfs,
    JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
?>
<div
    class="uaflipbook-catalog uafb-layout-<?php echo htmlspecialchars((string) ($this->catalog->display_mode ?? 'grid'), ENT_QUOTES, 'UTF-8'); ?>"
    data-uaflipbook
    data-pages-label="<?php echo Text::_('COM_UAFLIPBOOK_PAGES'); ?>"
    data-pdf-label="<?php echo Text::_('COM_UAFLIPBOOK_PDF_LABEL'); ?>"
    data-pdf-error="<?php echo Text::_('COM_UAFLIPBOOK_PDF_LOAD_ERROR'); ?>"
    style="--uafb-columns:<?php echo max(2, min(6, (int) ($this->catalog->columns_count ?? 3))); ?>;"
    data-display-mode="<?php echo htmlspecialchars((string) ($this->catalog->display_mode ?? 'grid'), ENT_QUOTES, 'UTF-8'); ?>"
>
    <header class="uafb-heading">
        <div>
            <h1><?php echo htmlspecialchars($this->catalog->title, ENT_QUOTES, 'UTF-8'); ?></h1>
            <?php if ($this->catalog->description): ?>
                <p><?php echo nl2br(htmlspecialchars($this->catalog->description, ENT_QUOTES, 'UTF-8')); ?></p>
            <?php endif; ?>
        </div>

    </header>

    <div class="uafb-grid" data-grid>
        <?php foreach ($this->pdfs as $pdf): ?>
            <article class="uafb-card" data-pdf-card>
                <button class="uafb-cover" type="button" data-open-book aria-label="<?php echo htmlspecialchars($pdf['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="uafb-cover-placeholder">PDF</span>
                </button>
                <h3><a href="<?php echo htmlspecialchars($pdf['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($pdf['title'], ENT_QUOTES, 'UTF-8'); ?></a></h3>
                <a class="uafb-pdf-direct" href="<?php echo htmlspecialchars($pdf['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo Text::_('COM_UAFLIPBOOK_OPEN_PDF'); ?></a>
            </article>
        <?php endforeach; ?>
    </div>
    <nav class="uafb-pagination" data-pagination></nav>
    <script type="application/json" data-pdfs><?php echo $pdfJson; ?></script>

    <div class="uafb-viewer" data-viewer hidden role="dialog" aria-modal="true">
        <div class="uafb-toolbar">
            <strong data-book-title></strong>
            <button type="button" data-zoom-out aria-label="<?php echo Text::_('COM_UAFLIPBOOK_ZOOM_OUT'); ?>">−</button>
            <button type="button" data-zoom-in aria-label="<?php echo Text::_('COM_UAFLIPBOOK_ZOOM_IN'); ?>">+</button>
            <span data-page-count></span>
            <button type="button" data-fullscreen aria-label="<?php echo Text::_('COM_UAFLIPBOOK_FULLSCREEN'); ?>">⛶</button>
            <button type="button" data-close aria-label="<?php echo Text::_('COM_UAFLIPBOOK_CLOSE'); ?>">×</button>
        </div>

        <div class="uafb-stage">
            <button type="button" data-prev aria-label="<?php echo Text::_('COM_UAFLIPBOOK_PREVIOUS'); ?>">‹</button>
            <div class="uafb-pages">
                <canvas data-page-left></canvas>
                <canvas data-page-right></canvas>
            </div>
            <button type="button" data-next aria-label="<?php echo Text::_('COM_UAFLIPBOOK_NEXT'); ?>">›</button>
        </div>

        <p class="uafb-error" data-viewer-error role="alert" hidden></p>

        <div class="uafb-bottom">
            <span data-page-label>1</span>
            <input
                type="range"
                min="1"
                value="1"
                data-page-range
                aria-label="<?php echo Text::_('COM_UAFLIPBOOK_PAGE'); ?>"
            >
        </div>
    </div>
</div>

<footer class="uafb-footer-ad">
    <?php if ($this->bannerHtml): ?>
        <?php echo $this->bannerHtml; ?>
    <?php else: ?>
        <a href="<?php echo htmlspecialchars($this->allProjectsUrl, ENT_QUOTES, 'UTF-8'); ?>" rel="noopener" target="_blank">
            <?php echo Text::_('COM_UAFLIPBOOK_MORE_TOOLS'); ?>
        </a>
    <?php endif; ?>
</footer>
