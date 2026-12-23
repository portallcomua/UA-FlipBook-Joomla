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
    public string $bannerHtml = '';
    public string $allProjectsUrl = 'https://uaserver.pp.ua/';

    public function display($tpl = null): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select('id,title,description,created,folders,files,preview_page')->from('#__uaflipbook_catalogs')->order('title ASC'));
        $this->items = (array) $db->loadObjectList();
        $root = realpath(JPATH_ROOT);
        foreach ($this->items as $item) {
            $item->preview_url = '';
            $candidates = json_decode((string) $item->files, true) ?: [];
            $folders = json_decode((string) $item->folders, true) ?: [];
            foreach ($folders as $folder) {
                $base = realpath(JPATH_ROOT . '/' . trim(str_replace('\\\\', '/', (string) $folder), '/'));
                if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) continue;
                try {
                    $iterator = new \\RecursiveIteratorIterator(new \\RecursiveDirectoryIterator($base, \\FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $entry) {
                        if ($entry->isFile() && strtolower($entry->getExtension()) === 'pdf') {
                            $candidates[] = str_replace(JPATH_ROOT . DIRECTORY_SEPARATOR, '', $entry->getPathname());
                            break;
                        }
                    }
                } catch (\\Throwable $e) {}
            }
            foreach ($candidates as $candidate) {
                $candidate = ltrim(str_replace('\\\\', '/', (string) $candidate), '/');
                if (!$candidate || str_contains($candidate, '..') || strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'pdf') continue;
                $real = realpath(JPATH_ROOT . '/' . $candidate);
                if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real) && is_readable($real)) {
                    $item->preview_url = rtrim(Uri::root(), '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $candidate)));
                    break;
                }
            }
            $item->preview_page = max(1, (int) ($item->preview_page ?? 1));
        }

        $this->bannerHtml = \UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();
        $this->allProjectsUrl = \UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
        parent::display($tpl);
    }
}
