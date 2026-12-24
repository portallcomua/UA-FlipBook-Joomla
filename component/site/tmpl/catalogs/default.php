<?php
defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$webAssets = $this->getDocument()->getWebAssetManager();
$assetVersion = (string) @filemtime(JPATH_ROOT . '/media/com_uaflipbook/js/catalog-covers.js');
$assetVersion = $assetVersion ?: '1';
$webAssets->registerAndUseStyle('com_uaflipbook.viewer', 'media/com_uaflipbook/css/flipbook.css?v=' . $assetVersion);
$webAssets->registerAndUseScript('com_uaflipbook.catalogcovers', 'media/com_uaflipbook/js/catalog-covers.js?v=' . $assetVersion, [], ['defer' => true, 'type' => 'module']);
?>
<div class="uaflipbook-catalog uafb-category-list">
    <header class="uafb-heading"><h1><?php echo Text::_('COM_UAFLIPBOOK_ALL_CATALOGS'); ?></h1></header>
    <div class="uafb-category-grid" style="--uafb-columns:<?php echo max(2, min(6, (int) $this->columnsCount)); ?>;">
        <?php foreach ($this->items as $item): ?>
            <article class="uafb-category-card">
                <a class="uafb-category-link" href="<?php echo Route::_('index.php?option=com_uaflipbook&view=catalog&id=' . (int) $item->id); ?>" aria-label="<?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="uafb-category-cover">
                        <?php if ($item->preview_url): ?>
                            <canvas data-cover-url="<?php echo htmlspecialchars($item->preview_url, ENT_QUOTES, 'UTF-8'); ?>" data-cover-page="<?php echo (int) $item->preview_page; ?>" data-cover-error="<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_COVER_RENDER_ERROR'), ENT_QUOTES, 'UTF-8'); ?>" data-cover-load-error="<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_COVER_LOAD_ERROR'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?>"></canvas>
                        <?php else: ?><span aria-hidden="true">PDF</span><?php endif; ?>
                    </div>
                    <h2><?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?></h2>
                </a>
                <?php if ($item->description): ?><p><?php echo htmlspecialchars($item->description, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if (!$this->items): ?><p><?php echo Text::_('COM_UAFLIPBOOK_NO_CATALOGS'); ?></p><?php endif; ?>
    </div>
</div>
<footer class="uafb-footer-ad">
    <?php if ($this->bannerHtml): ?><?php echo $this->bannerHtml; ?>
    <?php else: ?><a href="<?php echo htmlspecialchars($this->allProjectsUrl, ENT_QUOTES, 'UTF-8'); ?>" rel="noopener" target="_blank"><?php echo Text::_('COM_UAFLIPBOOK_MORE_TOOLS'); ?></a><?php endif; ?>
</footer>
