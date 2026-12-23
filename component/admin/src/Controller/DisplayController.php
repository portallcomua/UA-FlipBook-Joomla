<?php
namespace UAServer\Component\UAFlipBook\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\Folder;

class DisplayController extends BaseController
{
    protected $default_view = 'dashboard';

    private function auth(): void
    {
        if (!Factory::getApplication()->getIdentity()->authorise('core.manage', 'com_uaflipbook')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    private function paths(string $input, bool $pdfOnly): array
    {
        $paths = [];
        foreach (preg_split('/[\r\n,;]+/', $input) ?: [] as $path) {
            $path = trim(str_replace('\\\\', '/', trim($path)));
            if (!$path || str_contains($path, '..') || str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path)) {
                continue;
            }
            if ($pdfOnly && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
                continue;
            }
            $paths[] = trim($path, '/');
        }
        return array_values(array_unique($paths));
    }

    private function countPdfs(array $files, array $folders): int
    {
        $found = [];
        $root = realpath(JPATH_ROOT);
        foreach ($files as $file) {
            $real = realpath(JPATH_ROOT . '/' . $file);
            if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real) && strtolower(pathinfo($real, PATHINFO_EXTENSION)) === 'pdf') {
                $found[$real] = true;
            }
        }
        foreach ($folders as $folder) {
            $base = realpath(JPATH_ROOT . '/' . $folder);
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
            }
        }
        return count($found);
    }

    public function save(): void
    {
        $this->checkToken();
        $this->auth();
        $app = Factory::getApplication();
        $input = $app->getInput();
        $id = $input->post->getInt('id');
        $title = trim($input->post->getString('title'));
        if ($title === '') {
            $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_TITLE_REQUIRED'), 'error');
            $this->setRedirect('index.php?option=com_uaflipbook');
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        if (!$id && !\UAServer\Component\UAFlipBook\Administrator\Model\License::isPro()) {
            $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from('#__uaflipbook_catalogs'));
            if ((int) $db->loadResult() >= 2) {
                $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_FREE_CATALOG_LIMIT'), 'warning');
                $this->setRedirect('index.php?option=com_uaflipbook');
                return;
            }
        }

        $selected = (array) $input->post->get('selected_files', [], 'array');
        $selectedText = implode("\n", array_map('strval', $selected));
        $files = array_values(array_unique(array_merge(
            $this->paths((string) $input->post->get('files', '', 'RAW'), true),
            $this->paths($selectedText, true)
        )));
        $folders = $this->paths((string) $input->post->get('folders', '', 'RAW'), false);

        if (!\UAServer\Component\UAFlipBook\Administrator\Model\License::isPro() && $this->countPdfs($files, $folders) > 10) {
            $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_FREE_PDF_LIMIT_ERROR'), 'warning');
            $this->setRedirect('index.php?option=com_uaflipbook' . ($id ? '&edit_id=' . $id : ''));
            return;
        }

        $now = Factory::getDate()->toSql();
        $record = (object) [
            'title' => $title,
            'description' => strip_tags((string) $input->post->get('description', '', 'RAW')),
            'folders' => json_encode($folders),
            'files' => json_encode($files),
            'modified' => $now,
        ];
        if ($id) {
            $record->id = $id;
            $db->updateObject('#__uaflipbook_catalogs', $record, 'id');
        } else {
            $record->created = $now;
            $db->insertObject('#__uaflipbook_catalogs', $record, 'id');
        }
        $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_CATALOG_SAVED'));
        $this->setRedirect('index.php?option=com_uaflipbook');
    }

    public function licenseRefresh(): void
    {
        $this->checkToken();
        $this->auth();
        $status = \UAServer\Component\UAFlipBook\Administrator\Model\License::status(true);
        $message = !empty($status['valid']) ? Text::_('COM_UAFLIPBOOK_PRO_ACTIVE') : Text::_('COM_UAFLIPBOOK_PRO_NOT_ACTIVE');
        Factory::getApplication()->enqueueMessage($message);
        $this->setRedirect('index.php?option=com_uaflipbook');
    }

    public function saveLicense(): void
    {
        $this->checkToken();
        $this->auth();
        $app = Factory::getApplication();
        $input = $app->getInput();
        $email = strtolower(trim($input->post->getString('license_email')));
        $key = trim($input->post->getString('license_key'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_INVALID_EMAIL'), 'error');
            $this->setRedirect('index.php?option=com_uaflipbook');
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . '=' . $db->quote('com_uaflipbook'))
            ->where($db->quoteName('type') . '=' . $db->quote('component'))
            ->where($db->quoteName('client_id') . '=1');
        $db->setQuery($query);
        $params = json_decode((string) $db->loadResult(), true) ?: [];
        $params['license_email'] = $email;
        $params['license_key'] = $key;
        $update = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . '=' . $db->quote(json_encode($params, JSON_UNESCAPED_UNICODE)))
            ->where($db->quoteName('element') . '=' . $db->quote('com_uaflipbook'))
            ->where($db->quoteName('type') . '=' . $db->quote('component'))
            ->where($db->quoteName('client_id') . '=1');
        $db->setQuery($update)->execute();
        foreach (glob(JPATH_CACHE . '/uaflipbook-license-*.json') ?: [] as $cacheFile) {
            @unlink($cacheFile);
        }
        $status = \UAServer\Component\UAFlipBook\Administrator\Model\License::status(true);
        $app->enqueueMessage(!empty($status['valid']) ? Text::_('COM_UAFLIPBOOK_PRO_ACTIVE') : Text::_('COM_UAFLIPBOOK_LICENSE_CHECKED'));
        $this->setRedirect('index.php?option=com_uaflipbook');
    }

    public function delete(): void
    {
        $this->checkToken();
        $this->auth();
        $id = Factory::getApplication()->getInput()->getInt('id');
        if ($id) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->delete('#__uaflipbook_catalogs')->where('id=' . (int) $id))->execute();
        }
        $this->setRedirect('index.php?option=com_uaflipbook');
    }

    public function upload(): void
    {
        $this->checkToken();
        $this->auth();
        $app = Factory::getApplication();
        $directory = JPATH_ROOT . '/images/pdf';
        if (!is_dir($directory)) {
            Folder::create($directory);
        }

        $uploaded = 0;
        foreach ((array) $app->getInput()->files->get('pdfs', [], 'array') as $file) {
            $temporary = (string) ($file['tmp_name'] ?? '');
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'pdf'
                || (int) ($file['size'] ?? 0) > 52428800
                || !is_uploaded_file($temporary)
                || !is_file($temporary)) {
                continue;
            }

            $signature = file_get_contents($temporary, false, null, 0, 5);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temporary);
            if ($signature !== '%PDF-' || !in_array($mime, ['application/pdf', 'application/octet-stream'], true)) {
                continue;
            }

            $name = preg_replace('/[^a-zA-Z0-9._-]+/', '-', basename((string) $file['name']));
            $destination = $directory . '/' . $name;
            if (file_exists($destination)) {
                $destination = $directory . '/' . bin2hex(random_bytes(6)) . '-' . $name;
            }
            if (move_uploaded_file($temporary, $destination)) {
                $uploaded++;
            }
        }
        $app->enqueueMessage(Text::sprintf('COM_UAFLIPBOOK_UPLOAD_COMPLETE', $uploaded));
        $this->setRedirect('index.php?option=com_uaflipbook');
    }
}
