<?php
namespace UAServer\Component\UAFlipBook\Administrator\View\Dashboard;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;

class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public array $license = [];
    public string $checkoutUrl = '';
    public string $privatUrl = '';
    public string $price = '';
    public string $version = '1.0.4';
    public ?object $editItem = null;
    public array $availableFiles = [];
    public int $pdfCount = 0;
    public int $catalogCount = 0;
    public int $freeCatalogsRemaining = 2;
    public array $licenseCredentials = [];
    public array $pdfCounts = [];
    public string $bannerHtml = '';
    public string $allProjectsUrl = 'https://uaserver.pp.ua/';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        if (!$app->getIdentity()->authorise('core.manage', 'com_uaflipbook')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->order('title ASC'));
        $this->items = (array) $db->loadObjectList();
        $this->catalogCount = count($this->items);

        foreach ($this->items as $item) {
            $files = json_decode((string) $item->files, true) ?: [];
            $folders = json_decode((string) $item->folders, true) ?: [];
            $found = [];
            $root = realpath(JPATH_ROOT);

            foreach ($files as $file) {
                $real = realpath(JPATH_ROOT . '/' . ltrim((string) $file, '/'));
                if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR)
                    && is_file($real) && strtolower(pathinfo($real, PATHINFO_EXTENSION)) === 'pdf') {
                    $found[$real] = true;
                }
            }

            foreach ($folders as $folder) {
                $base = realpath(JPATH_ROOT . '/' . ltrim((string) $folder, '/'));
                if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) {
                    continue;
                }
                try {
                    $iterator = new \\RecursiveIteratorIterator(new \\RecursiveDirectoryIterator($base, \\FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $entry) {
                        $real = $entry->getRealPath();
                        if ($entry->isFile() && $real && strtolower($entry->getExtension()) === 'pdf') {
                            $found[$real] = true;
                        }
                    }
                } catch (\\Throwable $e) {
                    // Ignore inaccessible folders in the informational counter.
                }
            }

            $count = count($found);
            $this->pdfCount += $count;
            $this->pdfCounts[(int) $item->id] = $count;
        }

        $editId = $app->getInput()->getInt('edit_id');
        if ($editId) {
            $db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->where('id=' . (int) $editId));
            $this->editItem = $db->loadObject();
        }

        $base = JPATH_ROOT . '/images/pdf';
        $root = realpath(JPATH_ROOT);
        if (is_dir($base)) {
            try {
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    if (!$file->isFile() || strtolower($file->getExtension()) !== 'pdf') {
                        continue;
                    }
                    $real = $file->getRealPath();
                    if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                        $this->availableFiles[] = str_replace(JPATH_ROOT . DIRECTORY_SEPARATOR, '', $real);
                    }
                    if (count($this->availableFiles) >= 500) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        sort($this->availableFiles, SORT_NATURAL | SORT_FLAG_CASE);

        $this->license = \UAServer\Component\UAFlipBook\Administrator\Model\License::status();
        $this->licenseCredentials = \UAServer\Component\UAFlipBook\Administrator\Model\License::credentials();
        $this->checkoutUrl = \UAServer\Component\UAFlipBook\Administrator\Model\License::checkoutUrl();
        $this->privatUrl = \UAServer\Component\UAFlipBook\Administrator\Model\License::privatUrl();
        $this->price = \UAServer\Component\UAFlipBook\Administrator\Model\License::price();
        $this->bannerHtml = \UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();
        $this->allProjectsUrl = \UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
        $this->freeCatalogsRemaining = max(0, 2 - $this->catalogCount);
        parent::display($tpl);
    }
}
