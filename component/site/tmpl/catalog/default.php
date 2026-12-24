<?php
defined('_JEXEC') or die;

use Joomla\\CMS\\Language\\Text;

$webAssets = $this->getDocument()->getWebAssetManager();
$webAssets->registerAndUseStyle('com_uaflipbook.viewer', 'media/com_uaflipbook/css/flipbook.css?v=1.3.0');
$webAssets->registerAndUseScript('com_uaflipbook.viewer', 'media/com_uaflipbook/js/flipbook.js?v=1.3.0', [], ['defer' => true, 'type' => 'module']);
$pdfJson = json_encode($this->pdfs, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$primaryPdf = $this->pdfs[0] ?? null;
?>
<div class="uaflipbook-catalog uafb-direct-reader" data-uaflipbook
     data-auto-open="<?php echo $primaryPdf ? '1' : '0'; ?>"
     data-pages-label="<?php echo Text::_('COM_UAFLIPBOOK_PAGES'); ?>"
     data-pdf-label="<?php echo Text::_('COM_UAFLIPBOOK_PDF_LABEL'); ?>"
     data-pdf-error="<?php echo Text::_('COM_UAFLIPBOOK_PDF_LOAD_ERROR'); ?>"
     data-loading-label="Підготовка журналу…" data-page-label="Сторінка">
    <header class="uafb-heading"><div>
        <h1><?php echo htmlspecialchars($this->catalog->title, ENT_QUOTES, 'UTF-8'); ?></h1>
        <?php if ($this->catalog->description): ?><p><?php echo nl2br(htmlspecialchars($this->catalog->description, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
    </div></header>

    <div data-grid hidden></div>
    <script type="application/json" data-pdfs><?php echo $pdfJson; ?></script>
    <div class="uafb-reader-fallback" data-reader-fallback <?php echo $primaryPdf ? '' : 'hidden'; ?>>
        <?php if ($primaryPdf): ?>
            <p>Якщо переглядач не завантажився, відкрийте PDF-файл напряму:</p>
            <a href="<?php echo htmlspecialchars($primaryPdf['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($primaryPdf['title'], ENT_QUOTES, 'UTF-8'); ?></a>
        <?php else: ?><p>У цьому каталозі поки немає доступного PDF-файлу.</p><?php endif; ?>
    </div>
    <div class="uafb-viewer" data-viewer hidden role="dialog" aria-modal="true" aria-label="Переглядач книги">
        <div class="uafb-toolbar">
            <strong data-book-title></strong>
            <button type="button" data-zoom-out aria-label="Зменшити">−</button>
            <button type="button" data-zoom-in aria-label="Збільшити">+</button>
            <span data-page-count></span>
            <a class="uafb-download" data-download-pdf href="#" download hidden>Скачати PDF</a>
            <button type="button" data-fullscreen aria-label="На весь екран">⛶</button>
            <button type="button" data-close aria-label="Закрити">×</button>
        </div>
        <div class="uafb-stage">
            <button type="button" data-prev aria-label="Попередня сторінка">‹</button>
            <div class="uafb-book-host" data-book-host></div>
            <button type="button" data-next aria-label="Наступна сторінка">›</button>
        </div>
        <p class="uafb-book-loading" data-book-loading>Підготовка журналу…</p>
        <p class="uafb-error" data-viewer-error role="alert" hidden></p>
        <div class="uafb-bottom"><span data-page-label>1</span><input type="range" min="1" value="1" data-page-range aria-label="Сторінка"></div>
    </div>
</div>
<footer class="uafb-footer-ad">
    <?php if ($this->bannerHtml): ?><?php echo $this->bannerHtml; ?>
    <?php else: ?><a href="<?php echo htmlspecialchars($this->allProjectsUrl, ENT_QUOTES, 'UTF-8'); ?>" rel="noopener" target="_blank"><?php echo Text::_('COM_UAFLIPBOOK_MORE_TOOLS'); ?></a><?php endif; ?>
</footer>
