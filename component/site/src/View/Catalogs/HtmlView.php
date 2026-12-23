<?php
namespace UAServer\Component\UAFlipBook\Site\View\Catalogs;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Uri\Uri;

require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/Project.php';

class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public int $columnsCount = 3;
    public string $bannerHtml = '';
    public string $allProjectsUrl = 'https://uaserver.pp.ua/';

    public function display($tpl = null): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        // Older installations may retain the pre-preview_page schema after an update.
        // Repair it before querying, and use a safe default if ALTER is unavailable.
        $tableName = $db->getPrefix() . 'uaflipbook_catalogs';
        $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
        if (!isset($columns['preview_page'])) {
            try {
                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName($tableName)
                    . ' ADD ' . $db->quoteName('preview_page')
                    . ' int unsigned NOT NULL DEFAULT 1'
                )->execute();
            } catch (\Throwable $e) {
                // A concurrent request or restricted database user may prevent the repair.
            }
            $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
        }
        $previewColumn = isset($columns['preview_page']) ? 'preview_page' : '1 AS preview_page';
        $db->setQuery(
            $db->getQuery(true)
                ->select('id,title,description,created,folders,files,pdf_titles,columns_count,display_mode,cover_file,' . $previewColumn)
                ->from('#__uaflipbook_catalogs')
                ->order('title ASC')
        );
        $this->items = (array) $db->loadObjectList();
        $root = realpath(JPATH_ROOT);
        foreach ($this->items as $item) {
            $item->preview_url = '';
            $candidates = json_decode((string) $item->files, true) ?: [];
            if (!empty($item->cover_file)) array_unshift($candidates, (string) $item->cover_file);
            $item->columns_count = max(2, min(6, (int) ($item->columns_count ?? 3)));
            $item->display_mode = in_array(($item->display_mode ?? 'grid'), ['grid', 'list', 'magazine'], true) ? $item->display_mode : 'grid';
            $folders = json_decode((string) $item->folders, true) ?: [];
            foreach ($folders as $folder) {
                $base = realpath(JPATH_ROOT . '/' . trim(str_replace('\\', '/', (string) $folder), '/'));
                if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) continue;
                try {
                    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $entry) {
                        if ($entry->isFile() && strtolower($entry->getExtension()) === 'pdf') {
                            $candidates[] = str_replace(JPATH_ROOT . DIRECTORY_SEPARATOR, '', $entry->getPathname());
                            break;
                        }
                    }
                } catch (\Throwable $e) {}
            }
            foreach ($candidates as $candidate) {
                $candidate = ltrim(str_replace('\\', '/', (string) $candidate), '/');
                if (!$candidate || str_contains($candidate, '..') || strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'pdf') continue;
                $real = realpath(JPATH_ROOT . '/' . $candidate);
                if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real) && is_readable($real)) {
                    $item->preview_url = rtrim(Uri::root(), '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $candidate)));
                    break;
                }
            }
            $item->preview_page = max(1, (int) ($item->preview_page ?? 1));
        }

        if (!empty($this->items[0]->columns_count)) $this->columnsCount = max(2, min(6, (int) $this->items[0]->columns_count));
        $this->bannerHtml = \UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();
        $this->allProjectsUrl = \UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
        parent::display($tpl);
    }
}
