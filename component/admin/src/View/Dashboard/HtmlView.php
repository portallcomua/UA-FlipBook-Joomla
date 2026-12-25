<?php
namespace UAServer\Component\UAFlipBook\Administrator\View\Dashboard;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Uri\Uri;

class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public array $license = [];
    public string $checkoutUrl = '';
    public string $privatUrl = '';
    public string $price = '';
    public string $version = '1.3.1';
    public ?object $editItem = null;
    public array $availableFiles = [];
    public int $pdfCount = 0;
    public int $catalogCount = 0;
    public int $freeCatalogsRemaining = 2;
    public array $licenseCredentials = [];
    public array $pdfCounts = [];
    public string $previewPdfUrl = '';
    public string $bannerHtml = '';
    public string $allProjectsUrl = 'https://uaserver.pp.ua/';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        if (!$app->getIdentity()->authorise('core.manage', 'com_uaflipbook')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $versionQuery = $db->getQuery(true)
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_uaflipbook'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'));
        $db->setQuery($versionQuery);
        $manifestCache = json_decode((string) $db->loadResult(), true) ?: [];
        $this->version = (string) ($manifestCache['version'] ?? $this->version);
        $db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->order('title ASC'));
        $this->items = (array) $db->loadObjectList();
        $this->catalogCount = count($this->items);

        foreach ($this->items as $item) {
            $files = json_decode((string) $item->files, true) ?: [];
            $folders = json_decode((string) $item->folders, true) ?: [];
            $found = [];
            $root = realpath(JPATH_ROOT);

            foreach ($files as $file) {
                if (\UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf::isRemoteUrl((string) $file)) {
                    $found[(string) $file] = true;
                    continue;
                }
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
                    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $entry) {
                        $real = $entry->getRealPath();
                        if ($entry->isFile() && $real && strtolower($entry->getExtension()) === 'pdf') {
                            $found[$real] = true;
                        }
                    }
                } catch (\Throwable $e) {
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

        // Find PDF files throughout the site, excluding private/system directories.
        $root = realpath(JPATH_ROOT);
        if ($root) {
            $excluded = ['administrator', 'cache', 'tmp', 'logs', '.git', 'vendor'];
            try {
                $directory = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
                $filter = new \RecursiveCallbackFilterIterator($directory, static function ($current) use ($root, $excluded): bool {
                    if ($current->isLink()) return false;
                    if ($current->isDir()) {
                        $realPath = $current->getRealPath();
                        if (!$realPath || !str_starts_with($realPath, $root . DIRECTORY_SEPARATOR)) return false;
                        $relative = ltrim(substr($realPath, strlen($root)), DIRECTORY_SEPARATOR);
                        $first = explode(DIRECTORY_SEPARATOR, $relative)[0] ?? '';
                        return !in_array(strtolower($first), $excluded, true);
                    }
                    return $current->isFile() && strtolower($current->getExtension()) === 'pdf';
                });
                $iterator = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::LEAVES_ONLY);
                foreach ($iterator as $file) {
                    if (!$file->isFile() || $file->isLink() || strtolower($file->getExtension()) !== 'pdf') continue;
                    $real = $file->getRealPath();
                    if ($real && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                        $this->availableFiles[] = str_replace($root . DIRECTORY_SEPARATOR, '', $real);
                    }
                    if (count($this->availableFiles) >= 2000) break;
                }
            } catch (\Throwable $e) {
                // Ignore inaccessible directories and keep the admin usable.
            }
        }
        sort($this->availableFiles, SORT_NATURAL | SORT_FLAG_CASE);
        $root = realpath(JPATH_ROOT);
        $previewCandidates = [];
        if ($this->editItem) {
            $previewCandidates = [];
            if (!empty($this->editItem->cover_file)) {
                $previewCandidates[] = (string) $this->editItem->cover_file;
            }
            foreach (json_decode((string) $this->editItem->files, true) ?: [] as $file) {
                $previewCandidates[] = (string) $file;
            }
            $editFolders = json_decode((string) $this->editItem->folders, true) ?: [];
            foreach ($editFolders as $folder) {
                $folder = trim(str_replace('\\', '/', (string) $folder), '/');
                if ($folder === '' || str_contains($folder, '..')) continue;
                $base = realpath(JPATH_ROOT . '/' . $folder);
                if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) continue;
                try {
                    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $entry) {
                        $real = $entry->getRealPath();
                        if ($entry->isFile() && $real && strtolower($entry->getExtension()) === 'pdf'
                            && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                            $previewCandidates[] = str_replace(JPATH_ROOT . DIRECTORY_SEPARATOR, '', $real);
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore inaccessible folders in the cover picker.
                }
            }
            $previewCandidates = array_values(array_unique($previewCandidates));
        }
        if (!$previewCandidates) $previewCandidates = $this->availableFiles;
        $root = realpath(JPATH_ROOT);
        foreach ($previewCandidates as $candidate) {
            if (\UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf::isRemoteUrl((string) $candidate)) {
                $this->previewPdfUrl = \UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf::adminProxyUrl((string) $candidate);
                break;
            }
            $candidate = ltrim(str_replace('\\', '/', (string) $candidate), '/');
            if (!$candidate || str_contains($candidate, '..') || strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'pdf') continue;
            $real = realpath(JPATH_ROOT . '/' . $candidate);
            if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real) && is_readable($real)) {
                $siteRoot = rtrim(Uri::root(false), '/') . '/';
                $siteRoot = preg_replace('#/administrator/?$#i', '/', $siteRoot);
                $this->previewPdfUrl = $siteRoot . implode('/', array_map('rawurlencode', explode('/', $candidate)));
                break;
            }
        }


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
