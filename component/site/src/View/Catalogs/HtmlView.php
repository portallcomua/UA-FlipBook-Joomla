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

    /**
     * Bring old catalog tables forward without ever querying a missing column.
     * A restricted DB user must not turn the public catalog into a fatal error.
     */
    private function ensureCatalogColumns($db, string $tableName): array
    {
        $table = $db->quoteName($tableName);
        $migrations = [
            'preview_page' => $db->quoteName('preview_page') . ' int unsigned NOT NULL DEFAULT 1',
            'pdf_titles' => $db->quoteName('pdf_titles') . ' mediumtext NULL',
            'columns_count' => $db->quoteName('columns_count') . ' tinyint unsigned NOT NULL DEFAULT 3',
            'display_mode' => $db->quoteName('display_mode') . " varchar(20) NOT NULL DEFAULT 'grid'",
            'cover_file' => $db->quoteName('cover_file') . ' varchar(500) NULL',
            'published' => $db->quoteName('published') . ' tinyint(1) NOT NULL DEFAULT 1',
        ];
        $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
        foreach ($migrations as $name => $definition) {
            if (isset($columns[$name])) {
                continue;
            }
            try {
                $db->setQuery('ALTER TABLE ' . $table . ' ADD ' . $definition)->execute();
            } catch (\Throwable $e) {
                // Continue with a safe SELECT alias below; the frontend must remain available.
            }
            $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
        }
        return $columns;
    }

    public function display($tpl = null): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $tableName = $db->getPrefix() . 'uaflipbook_catalogs';
        $columns = $this->ensureCatalogColumns($db, $tableName);

        // Select real columns only. Missing legacy columns receive harmless defaults.
        $fields = ['id', 'title', 'description', 'created', 'folders', 'files'];
        $defaults = [
            'pdf_titles' => 'NULL',
            'columns_count' => '3',
            'display_mode' => "'grid'",
            'cover_file' => 'NULL',
            'preview_page' => '1',
            'published' => '1',
        ];
        foreach ($defaults as $name => $fallback) {
            $fields[] = isset($columns[$name])
                ? $db->quoteName($name)
                : $fallback . ' AS ' . $db->quoteName($name);
        }

        $db->setQuery(
            $db->getQuery(true)
                ->select($fields)
                ->from($db->quoteName($tableName))
                ->order($db->quoteName('title') . ' ASC')
        );
        $this->items = array_values(array_filter((array) $db->loadObjectList(), static fn($item) => (int) ($item->published ?? 1) === 1));
        $root = realpath(JPATH_ROOT);

        foreach ($this->items as $item) {
            $item->preview_url = '';
            // The selected cover PDF is always first; it is the actual cover
            // source shown on the public catalogue page.
            $candidates = [];
            if (!empty($item->cover_file)) {
                $candidates[] = (string) $item->cover_file;
            }
            foreach (json_decode((string) ($item->files ?? ''), true) ?: [] as $file) {
                $candidates[] = (string) $file;
            }
            $candidates = array_values(array_unique($candidates));
            $item->columns_count = max(2, min(6, (int) ($item->columns_count ?? 3)));
            $item->display_mode = in_array(($item->display_mode ?? 'grid'), ['grid', 'list', 'magazine'], true)
                ? $item->display_mode : 'grid';
            $folders = json_decode((string) ($item->folders ?? ''), true) ?: [];

            foreach ($folders as $folder) {
                $base = realpath(JPATH_ROOT . '/' . trim(str_replace('\\', '/', (string) $folder), '/'));
                if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) {
                    continue;
                }
                try {
                    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $entry) {
                        if ($entry->isFile() && strtolower($entry->getExtension()) === 'pdf') {
                            $candidates[] = str_replace(JPATH_ROOT . DIRECTORY_SEPARATOR, '', $entry->getPathname());
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    // An inaccessible folder must not break other catalog cards.
                }
            }

            foreach ($candidates as $candidate) {
                $candidate = ltrim(str_replace('\\', '/', (string) $candidate), '/');
                if (!$candidate || str_contains($candidate, '..') || strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'pdf') {
                    continue;
                }
                $real = realpath(JPATH_ROOT . '/' . $candidate);
                if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real) && is_readable($real)) {
                    $item->preview_url = rtrim(Uri::root(false), '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $candidate)));
                    break;
                }
            }
            $item->preview_page = max(1, (int) ($item->preview_page ?? 1));
        }

        if (!empty($this->items[0]->columns_count)) {
            $this->columnsCount = max(2, min(6, (int) $this->items[0]->columns_count));
        }
        $this->bannerHtml = \UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();
        $this->allProjectsUrl = \UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
        parent::display($tpl);
    }
}
