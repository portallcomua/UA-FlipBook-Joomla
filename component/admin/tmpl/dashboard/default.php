<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

$pro = !empty($this->license['valid']);
$edit = $this->editItem;
$folders = $edit ? (json_decode((string) $edit->folders, true) ?: []) : [];
$files = $edit ? (json_decode((string) $edit->files, true) ?: []) : [];
$pdfTitles = $edit ? (json_decode((string) ($edit->pdf_titles ?? ''), true) ?: []) : [];
$coverFile = (string) ($edit->cover_file ?? ($files[0] ?? ''));
$siteRoot = rtrim(Uri::root(false), '/') . '/';
$siteRoot = preg_replace('#/administrator/?$#i', '/', $siteRoot);
$previewPage = max(1, (int) ($edit->preview_page ?? 1));
$webAssets = $this->getDocument()->getWebAssetManager();
$assetVersion = (string) @filemtime(JPATH_ROOT . '/media/com_uaflipbook/js/cover-picker.js');
$webAssets->registerAndUseScript('com_uaflipbook.coverpicker', 'media/com_uaflipbook/js/cover-picker.js?v=' . ($assetVersion ?: '1'), [], ['defer' => true, 'type' => 'module']);
?>
<div class="container-fluid">
    <h1><?php echo Text::_('COM_UAFLIPBOOK_ADMIN_TITLE'); ?></h1>

    <div class="card mb-3">
        <div class="card-header"><?php echo Text::_('COM_UAFLIPBOOK_CSV_EXPORT'); ?> / <?php echo Text::_('COM_UAFLIPBOOK_CSV_IMPORT'); ?></div>
        <div class="card-body d-flex flex-wrap gap-3 align-items-end">
            <div>
                <p class="mb-2"><?php echo Text::_('COM_UAFLIPBOOK_CSV_DESCRIPTION'); ?></p>
                <form method="post" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.exportCsv'); ?>">
                    <button class="btn btn-outline-primary" type="submit"><?php echo Text::_('COM_UAFLIPBOOK_CSV_EXPORT'); ?></button>
                    <?php echo HTMLHelper::_('form.token'); ?>
                </form>
            </div>
            <form method="post" enctype="multipart/form-data" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.importCsv'); ?>">
                <label class="form-label" for="uafb-csv-file"><?php echo Text::_('COM_UAFLIPBOOK_CSV_IMPORT'); ?></label>
                <input class="form-control mb-2" id="uafb-csv-file" type="file" name="csv_file" accept=".csv,text/csv" required>
                <button class="btn btn-primary" type="submit"><?php echo Text::_('COM_UAFLIPBOOK_CSV_IMPORT'); ?></button>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    </div>

    <p><?php echo Text::sprintf('COM_UAFLIPBOOK_VERSION_LABEL', htmlspecialchars($this->version, ENT_QUOTES, 'UTF-8')); ?></p>

    <div class="alert <?php echo $pro ? 'alert-success' : 'alert-info'; ?>">
        <?php if ($pro): ?>
            <strong><?php echo Text::_('COM_UAFLIPBOOK_PRO_ACTIVE'); ?></strong>
            <span><?php echo htmlspecialchars((string) ($this->license['status'] ?? 'active'), ENT_QUOTES, 'UTF-8'); ?></span>
        <?php else: ?>
            <strong><?php echo Text::_('COM_UAFLIPBOOK_FREE_STATUS'); ?></strong>
            <p><?php echo Text::sprintf('COM_UAFLIPBOOK_FREE_REMAINING', (int) $this->freeCatalogsRemaining); ?></p>
            <p><?php echo Text::sprintf('COM_UAFLIPBOOK_PDF_COUNT_TOTAL', (int) $this->pdfCount); ?> · <?php echo Text::_('COM_UAFLIPBOOK_FREE_PDF_LIMIT'); ?></p>
            <?php if ($this->checkoutUrl): ?>
                <a class="btn btn-success btn-sm" href="<?php echo htmlspecialchars($this->checkoutUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo Text::_('COM_UAFLIPBOOK_BUY_PRO_FREEMIUS'); ?> <?php echo htmlspecialchars($this->price, ENT_QUOTES, 'UTF-8'); ?></a>
            <?php endif; ?>
            <?php if ($this->privatUrl): ?>
                <a class="btn btn-primary btn-sm" href="<?php echo htmlspecialchars($this->privatUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo Text::_('COM_UAFLIPBOOK_BUY_PRO_PRIVAT'); ?></a>
            <?php endif; ?>
            <?php if (!$this->checkoutUrl && !$this->privatUrl): ?>
                <span><?php echo Text::_('COM_UAFLIPBOOK_PAYMENT_LINKS_UNAVAILABLE'); ?></span>
            <?php endif; ?>
        <?php endif; ?>
        <form class="mt-2" method="post" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.licenseRefresh'); ?>">
            <button class="btn btn-sm btn-outline-primary"><?php echo Text::_('COM_UAFLIPBOOK_CHECK_PRO'); ?></button>
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    </div>

    <details class="card mb-3">
        <summary class="card-header"><?php echo Text::_('COM_UAFLIPBOOK_LICENSE_SETTINGS'); ?></summary>
        <div class="card-body">
            <form method="post" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.saveLicense'); ?>">
                <label for="uafb-license-email"><?php echo Text::_('COM_UAFLIPBOOK_LICENSE_EMAIL'); ?></label>
                <input id="uafb-license-email" class="form-control mb-2" type="email" name="license_email" value="<?php echo htmlspecialchars((string) ($this->licenseCredentials['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <label for="uafb-license-key"><?php echo Text::_('COM_UAFLIPBOOK_LICENSE_KEY'); ?></label>
                <input id="uafb-license-key" class="form-control mb-2" type="password" name="license_key" autocomplete="new-password" value="<?php echo htmlspecialchars((string) ($this->licenseCredentials['key'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <button class="btn btn-outline-primary"><?php echo Text::_('COM_UAFLIPBOOK_SAVE_LICENSE'); ?></button>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    </details>

    <div class="card mb-4">
        <div class="card-header"><?php echo Text::_($edit ? 'COM_UAFLIPBOOK_EDIT_CATALOG' : 'COM_UAFLIPBOOK_CREATE_CATALOG'); ?></div>
        <div class="card-body">
            <form method="post" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.save'); ?>">
                <input type="hidden" name="id" value="<?php echo (int) ($edit->id ?? 0); ?>">
                <label><?php echo Text::_('COM_UAFLIPBOOK_TITLE'); ?></label>
                <input class="form-control mb-2" name="title" required maxlength="190" value="<?php echo htmlspecialchars((string) ($edit->title ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <label><?php echo Text::_('COM_UAFLIPBOOK_DESCRIPTION'); ?></label>
                <textarea class="form-control mb-2" name="description"><?php echo htmlspecialchars((string) ($edit->description ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                <label class="form-label" for="uafb-published"><?php echo Text::_('COM_UAFLIPBOOK_PUBLISHED'); ?></label>
                <select id="uafb-published" class="form-select mb-3" name="published">
                    <option value="1" <?php echo (int) ($edit->published ?? 1) === 1 ? 'selected' : ''; ?>><?php echo Text::_('COM_UAFLIPBOOK_PUBLISHED'); ?></option>
                    <option value="0" <?php echo (int) ($edit->published ?? 1) === 0 ? 'selected' : ''; ?>><?php echo Text::_('COM_UAFLIPBOOK_UNPUBLISHED'); ?></option>
                </select>
                <div class="uafb-admin-settings border rounded p-3 mb-3">
                    <h3 class="h5 mb-3"><?php echo Text::_('COM_UAFLIPBOOK_DISPLAY_SETTINGS'); ?></h3>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="uafb-columns"><?php echo Text::_('COM_UAFLIPBOOK_COLUMNS'); ?></label>
                            <select id="uafb-columns" class="form-select" name="columns_count">
                                <?php for ($n = 2; $n <= 6; $n++): ?>
                                    <option value="<?php echo $n; ?>" <?php echo (int) ($edit->columns_count ?? 3) === $n ? 'selected' : ''; ?>><?php echo $n; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="uafb-display-mode"><?php echo Text::_('COM_UAFLIPBOOK_DISPLAY_MODE'); ?></label>
                            <select id="uafb-display-mode" class="form-select" name="display_mode">
                                <option value="grid" <?php echo ($edit->display_mode ?? 'grid') === 'grid' ? 'selected' : ''; ?>><?php echo Text::_('COM_UAFLIPBOOK_MODE_GRID'); ?></option>
                                <option value="magazine" <?php echo ($edit->display_mode ?? '') === 'magazine' ? 'selected' : ''; ?>><?php echo Text::_('COM_UAFLIPBOOK_MODE_MAGAZINE'); ?></option>
                                <option value="list" <?php echo ($edit->display_mode ?? '') === 'list' ? 'selected' : ''; ?>><?php echo Text::_('COM_UAFLIPBOOK_MODE_LIST'); ?></option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="uafb-cover-file"><?php echo Text::_('COM_UAFLIPBOOK_COVER_FILE'); ?></label>
                            <select id="uafb-cover-file" class="form-select" name="cover_file" data-cover-file-select>
                                <option value=""><?php echo Text::_('COM_UAFLIPBOOK_FIRST_PDF_COVER'); ?></option>
                                <?php foreach (array_values(array_unique(array_merge($files, $this->availableFiles))) as $file): ?>
                                    <?php $fileUrl = $siteRoot . implode('/', array_map('rawurlencode', explode('/', $file))); ?>
                                    <option value="<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>" data-pdf-url="<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $coverFile === $file ? 'selected' : ''; ?>><?php echo htmlspecialchars(basename($file), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <label for="uafb-preview-page"><?php echo Text::_('COM_UAFLIPBOOK_COVER_PAGE'); ?></label>
                <div class="row g-2 align-items-start mb-3">
                    <div class="col-md-3">
                        <input id="uafb-preview-page" class="form-control" type="number" name="preview_page" min="1" max="999" value="<?php echo $previewPage; ?>" data-cover-page>
                        <div class="form-text"><?php echo Text::_('COM_UAFLIPBOOK_COVER_PAGE_HELP'); ?></div>
                        <div class="btn-group mt-2" role="group">
                            <button class="btn btn-outline-secondary" type="button" data-cover-prev>‹</button>
                            <button class="btn btn-outline-secondary" type="button" data-cover-next>›</button>
                            <button class="btn btn-primary" type="button" data-cover-preview><?php echo Text::_('COM_UAFLIPBOOK_PREVIEW_COVER'); ?></button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded p-2 text-center" style="min-height:180px;background:#f5f5f5">
                            <canvas data-cover-canvas style="max-width:100%;max-height:260px"></canvas>
                            <div class="small text-muted" data-cover-status
                                 data-loading-label="<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_COVER_LOADING'), ENT_QUOTES, 'UTF-8'); ?>"
                                 data-select-label="<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_COVER_SELECT_PDF'), ENT_QUOTES, 'UTF-8'); ?>"
                                 data-page-label="<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_COVER_PAGE_STATUS'), ENT_QUOTES, 'UTF-8'); ?>"
                                 data-error-label="<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_COVER_RENDER_FAILED'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $this->previewPdfUrl ? Text::_('COM_UAFLIPBOOK_COVER_PREVIEW_HINT') : Text::_('COM_UAFLIPBOOK_COVER_PREVIEW_NO_PDF'); ?></div>
                        </div>
                    </div>
                </div>
                <input type="hidden" data-cover-pdf-url value="<?php echo htmlspecialchars($this->previewPdfUrl, ENT_QUOTES, 'UTF-8'); ?>">

                <details class="mb-3" open>
                    <summary><?php echo Text::_('COM_UAFLIPBOOK_ADVANCED_SOURCES'); ?></summary>
                    <div class="pt-3">
                <label><?php echo Text::_('COM_UAFLIPBOOK_FOLDERS'); ?></label>
                <textarea class="form-control mb-2" name="folders" rows="3" placeholder="images/pdf/fridges&#10;images/catalogs/fridges"><?php echo htmlspecialchars(implode("\n", $folders), ENT_QUOTES, 'UTF-8'); ?></textarea>
                <div class="form-text"><?php echo Text::_('COM_UAFLIPBOOK_FOLDERS_HELP'); ?></div>
                <label><?php echo Text::_('COM_UAFLIPBOOK_EXTERNAL_URLS'); ?></label>
                <textarea class="form-control mb-2" name="external_urls" rows="3" placeholder="https://example.com/catalog.pdf"></textarea>
                <div class="form-text mb-2"><?php echo Text::_('COM_UAFLIPBOOK_EXTERNAL_URLS_HELP'); ?></div>
                <label class="form-check-label d-flex gap-2 align-items-start">
                    <input class="form-check-input mt-1" type="checkbox" name="external_keep_remote" value="1" checked>
                    <span><?php echo Text::_('COM_UAFLIPBOOK_EXTERNAL_KEEP_REMOTE'); ?><span class="d-block small text-muted"><?php echo Text::_('COM_UAFLIPBOOK_EXTERNAL_KEEP_REMOTE_HELP'); ?></span></span>
                </label>
                    </div>
                </details>
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <a class="btn btn-outline-primary btn-sm" href="<?php echo Route::_('index.php?option=com_uaflipbook'); ?>"><?php echo Text::_('COM_UAFLIPBOOK_FIND_ALL_PDFS'); ?></a>
                    <span class="small text-muted"><?php echo Text::sprintf('COM_UAFLIPBOOK_FOUND_PDFS', count($this->availableFiles)); ?></span>
                </div>
                <details class="mb-3">
                    <summary><?php echo Text::_('COM_UAFLIPBOOK_MANUAL_FILES'); ?></summary>
                    <div class="pt-3">
                        <label><?php echo Text::_('COM_UAFLIPBOOK_FILES'); ?></label>
                        <textarea class="form-control mb-2" name="files" rows="3" placeholder="images/flipbook/catalog.pdf&#10;https://example.com/catalog.pdf"><?php echo htmlspecialchars(implode("\n", $files), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text"><?php echo Text::_('COM_UAFLIPBOOK_FILES_HELP'); ?></div>
                    </div>
                </details>
                <input type="hidden" name="pdf_titles_json" value="<?php echo htmlspecialchars(json_encode($pdfTitles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>" data-uafb-titles-json>
                <?php if ($this->availableFiles): ?>
                    <details class="mb-3" open>
                        <summary><?php echo Text::_('COM_UAFLIPBOOK_SELECT_FILES'); ?> (<?php echo count($this->availableFiles); ?>)</summary>
                        <div class="d-flex gap-3 flex-wrap my-2">
                            <label><input type="checkbox" data-uafb-select-all> <?php echo Text::_('COM_UAFLIPBOOK_SELECT_ALL'); ?></label>
                            <span class="small text-muted"><?php echo Text::_('COM_UAFLIPBOOK_SELECT_HINT'); ?></span>
                        </div>
                        <div class="border rounded p-2" style="max-height:320px;overflow:auto">
                            <?php foreach ($this->availableFiles as $file): ?>
                                <label class="d-block py-1"><input type="checkbox" name="selected_files[]" value="<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>" data-uafb-pdf <?php echo in_array($file, $files, true) ? 'checked' : ''; ?>> <?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </details>
                    <div class="mt-3" data-uafb-selected-titles>
                        <h3 class="h6"><?php echo Text::_('COM_UAFLIPBOOK_CUSTOM_PDF_TITLES'); ?></h3>
                        <p class="form-text"><?php echo Text::_('COM_UAFLIPBOOK_CUSTOM_PDF_TITLES_HELP'); ?></p>
                        <div data-uafb-title-rows></div>
                    </div>
                    <script>
                    (() => {
                        const all = document.querySelector('[data-uafb-select-all]');
                        const boxes = Array.from(document.querySelectorAll('[data-uafb-pdf]'));
                        const hidden = document.querySelector('[data-uafb-titles-json]');
                        const rows = document.querySelector('[data-uafb-title-rows]');
                        if (!hidden || !rows) return;
                        let titles = {};
                        try { titles = JSON.parse(hidden.value || '{}') || {}; } catch (e) {}
                        const sync = () => {
                            rows.replaceChildren();
                            boxes.filter(box => box.checked).forEach(box => {
                                const path = box.value;
                                const row = document.createElement('div');
                                row.className = 'row g-2 align-items-center mb-2';
                                const file = document.createElement('div');
                                file.className = 'col-md-5 small text-break';
                                file.textContent = path;
                                const fieldWrap = document.createElement('div');
                                fieldWrap.className = 'col-md-7';
                                const field = document.createElement('input');
                                field.type = 'text';
                                field.className = 'form-control form-control-sm';
                                field.maxLength = 190;
                                field.placeholder = path.split('/').pop().replace(/\.pdf$/i, '');
                                field.value = titles[path] || '';
                                field.dataset.pdfTitlePath = path;
                                field.addEventListener('input', save);
                                fieldWrap.append(field);
                                row.append(file, fieldWrap);
                                rows.append(row);
                            });
                            save();
                        };
                        function save() {
                            const next = {};
                            rows.querySelectorAll('[data-pdf-title-path]').forEach(field => {
                                if (field.value.trim()) next[field.dataset.pdfTitlePath] = field.value.trim();
                            });
                            hidden.value = JSON.stringify(next);
                        }
                        all?.addEventListener('change', () => { boxes.forEach(box => box.checked = all.checked); sync(); });
                        boxes.forEach(box => box.addEventListener('change', () => {
                            if (all) all.checked = boxes.length > 0 && boxes.every(item => item.checked);
                            sync();
                        }));
                        if (all) all.checked = boxes.length > 0 && boxes.every(item => item.checked);
                        sync();
                    })();
                    </script>
                <?php else: ?>
                    <p class="small text-muted"><?php echo Text::_('COM_UAFLIPBOOK_NO_PDFS'); ?></p>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit"><?php echo Text::_($edit ? 'COM_UAFLIPBOOK_SAVE_CHANGES' : 'COM_UAFLIPBOOK_CREATE_CATALOG'); ?></button>
                <?php if ($edit): ?><a class="btn btn-secondary" href="<?php echo Route::_('index.php?option=com_uaflipbook'); ?>"><?php echo Text::_('COM_UAFLIPBOOK_CANCEL'); ?></a><?php endif; ?>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
            <hr>
            <form method="post" enctype="multipart/form-data" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.upload'); ?>">
                <label><?php echo Text::_('COM_UAFLIPBOOK_UPLOAD_PDFS'); ?></label>
                <input class="form-control mb-2" type="file" name="pdfs[]" accept=".pdf,application/pdf" multiple>
                <button class="btn btn-outline-primary"><?php echo Text::_('COM_UAFLIPBOOK_UPLOAD'); ?></button>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    </div>

    <div class="alert alert-info">
        <?php echo Text::_('COM_UAFLIPBOOK_PUBLISH_HELP'); ?>
    </div>

    <div class="card">
        <div class="card-header"><?php echo Text::_('COM_UAFLIPBOOK_YOUR_CATALOGS'); ?></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th><?php echo Text::_('COM_UAFLIPBOOK_TITLE'); ?></th><th><?php echo Text::_('COM_UAFLIPBOOK_PUBLISHED'); ?></th><th><?php echo Text::_('COM_UAFLIPBOOK_FOLDERS'); ?></th><th><?php echo Text::_('COM_UAFLIPBOOK_PDF_COUNT'); ?></th><th><?php echo Text::_('COM_UAFLIPBOOK_CREATED'); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($this->items as $item): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo (int) ($item->published ?? 1) === 1 ? Text::_('COM_UAFLIPBOOK_PUBLISHED') : Text::_('COM_UAFLIPBOOK_UNPUBLISHED'); ?></td>
                        <td><?php echo htmlspecialchars(implode(', ', json_decode((string) $item->folders, true) ?: []), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php $itemPdfCount = (int) ($this->pdfCounts[$item->id] ?? count(json_decode((string) $item->files, true) ?: [])); ?><?php if ($pro): ?><?php echo Text::sprintf('COM_UAFLIPBOOK_PDF_USED_PRO', $itemPdfCount); ?><?php else: ?><?php echo Text::sprintf('COM_UAFLIPBOOK_PDF_REMAINING', max(0, 10 - $itemPdfCount), $itemPdfCount); ?><?php endif; ?></td>
                        <td><?php echo htmlspecialchars($item->created, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_('index.php?option=com_uaflipbook&edit_id=' . (int) $item->id); ?>"><?php echo Text::_('COM_UAFLIPBOOK_EDIT'); ?></a>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?php $siteRoot = rtrim(Uri::root(false), '/') . '/'; $siteRoot = preg_replace('#/administrator/?$#i', '/', $siteRoot); echo htmlspecialchars($siteRoot . 'index.php?option=com_uaflipbook&view=catalog&id=' . (int) $item->id, ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::_('COM_UAFLIPBOOK_PREVIEW'); ?></a>
                            <div class="small mt-1"><span><?php echo Text::_('COM_UAFLIPBOOK_EMBED_CODE'); ?>:</span> <code>{uaflipbook id=<?php echo (int) $item->id; ?>}</code> <button type="button" class="btn btn-sm btn-link" onclick="navigator.clipboard.writeText('{uaflipbook id=<?php echo (int) $item->id; ?>}')"><?php echo Text::_('COM_UAFLIPBOOK_COPY_CODE'); ?></button></div>
                            <form class="d-inline" method="post" action="<?php echo Route::_('index.php?option=com_uaflipbook&task=display.delete'); ?>">
                                <input type="hidden" name="id" value="<?php echo (int) $item->id; ?>">
                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('<?php echo htmlspecialchars(Text::_('COM_UAFLIPBOOK_CONFIRM_DELETE'), ENT_QUOTES, 'UTF-8'); ?>')"><?php echo Text::_('COM_UAFLIPBOOK_DELETE'); ?></button>
                                <?php echo HTMLHelper::_('form.token'); ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$this->items): ?><tr><td colspan="6"><?php echo Text::_('COM_UAFLIPBOOK_NO_CATALOGS'); ?></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3 p-2 border-top small text-muted">UA FlipBook · UAServer · <a href="<?php echo htmlspecialchars($this->allProjectsUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo Text::_('COM_UAFLIPBOOK_MORE_TOOLS'); ?></a><?php if ($this->bannerHtml): ?><div class="mt-2"><?php echo $this->bannerHtml; ?></div><?php endif; ?></div>
</div>
