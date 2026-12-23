<?php
namespace UAServer\Component\UAFlipBook\Site\View\Catalog;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;

require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/License.php';
require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/Project.php';

class HtmlView extends BaseHtmlView
{
    public object $catalog;
    public array $pdfs = [];
    public string $bannerHtml = '';
    public string $allProjectsUrl = 'https://uaserver.pp.ua/';

    public function display($tpl = null): void
    {
        $id = Factory::getApplication()->getInput()->getInt('id');
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->where('id=' . (int) $id);
        $db->setQuery($query);
        $this->catalog = $db->loadObject();
        if (!$this->catalog) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_ERROR_CATALOG_NOT_FOUND'), 404);
        }

        $document = Factory::getApplication()->getDocument();
        $document->setTitle((string) $this->catalog->title);
        if (trim((string) $this->catalog->description) !== '') {
            $document->setDescription(strip_tags((string) $this->catalog->description));
        }
        $folders = json_decode((string) $this->catalog->folders, true) ?: [];
        $files = json_decode((string) $this->catalog->files, true) ?: [];
        $found = [];
        $titles = json_decode((string) ($this->catalog->pdf_titles ?? ''), true) ?: [];
        $root = realpath(JPATH_ROOT);
        $add = static function (string $path) use (&$found, $root, $titles): void {
            $path = ltrim(str_replace('\\', '/', $path), '/');
            if (!$path || str_contains($path, '..') || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') return;
            $real = realpath(JPATH_ROOT . '/' . $path);
            if (!$real || !$root || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) return;
            $found[$path] = [
                'path' => $path,
                'url' => rtrim(Uri::root(), '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $path))),
                'title' => trim((string) ($titles[$path] ?? '')) !== '' ? trim((string) $titles[$path]) : pathinfo($path, PATHINFO_FILENAME),
                'size' => (int) filesize($real),
            ];
        };

        foreach ($files as $file) $add((string) $file);
        foreach ($folders as $folder) {
            $folder = trim(str_replace('\\', '/', (string) $folder), '/');
            $base = realpath(JPATH_ROOT . '/' . $folder);
            if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) continue;
            try {
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $entry) {
                    if ($entry->isFile() && strtolower($entry->getExtension()) === 'pdf') {
                        $add(str_replace(JPATH_ROOT . DIRECTORY_SEPARATOR, '', $entry->getPathname()));
                    }
                }
            } catch (\Throwable $e) {
                // Skip inaccessible folders without breaking the catalog.
            }
        }
        ksort($found, SORT_NATURAL | SORT_FLAG_CASE);
        $this->pdfs = array_values($found);

        $license = \UAServer\Component\UAFlipBook\Administrator\Model\License::status();
        if (empty($license['valid'])) {
            $this->pdfs = array_slice($this->pdfs, 0, 10);
        }
        $this->bannerHtml = \UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();
        $this->allProjectsUrl = \UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
        parent::display($tpl);
    }
}
