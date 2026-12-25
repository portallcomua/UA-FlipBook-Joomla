<?php
namespace UAServer\Component\UAFlipBook\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\Folder;
use UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf;

require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/RemotePdf.php';

class DisplayController extends BaseController
{
    protected $default_view = 'dashboard';

    private function auth(): void
    {
        if (!Factory::getApplication()->getIdentity()->authorise('core.manage', 'com_uaflipbook')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    public function proxy(): void
    {
        $this->checkToken('get');
        $this->auth();
        $url = trim((string) Factory::getApplication()->getInput()->get('url', '', 'RAW'));
        if (!RemotePdf::isRemoteUrl($url)) {
            http_response_code(400);
            exit('Invalid URL.');
        }
        RemotePdf::stream($url, false);
    }

    private function paths(string $input, bool $pdfOnly): array
    {
        $paths = [];
        foreach (preg_split('/[\r\n]+/', $input) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($pdfOnly && RemotePdf::isRemoteUrl($line)) {
                $parts = parse_url($line);
                if (is_array($parts) && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) {
                    $paths[] = $line;
                }
                continue;
            }
            foreach (preg_split('/[,;]+/', $line) ?: [] as $path) {
                $path = trim(str_replace('\\', '/', trim($path)));
                if (!$path || str_contains($path, '..') || str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path)) {
                    continue;
                }
                if ($pdfOnly && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
                    continue;
                }
                $paths[] = trim($path, '/');
            }
        }
        return array_values(array_unique(array_filter($paths)));
    }


    /**
     * Import a remote PDF into images/flipbook. HTTPS only, redirects are
     * revalidated, and cURL is pinned to a public IPv4 address to mitigate SSRF.
     */
    private function downloadExternalPdf(string $url): string
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_CURL_REQUIRED'));
        }
        $maxBytes = 52428800;
        $currentUrl = trim($url);

        for ($redirect = 0; $redirect <= 3; $redirect++) {
            $parts = parse_url($currentUrl);
            if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || (isset($parts['port']) && (int) $parts['port'] !== 443)
                || str_contains((string) $parts['host'], '%')) {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_HTTPS_ONLY'));
            }
            $host = strtolower(rtrim((string) $parts['host'], '.'));
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_HOSTNAME_REQUIRED'));
            }
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (!is_array($records) || !$records) {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_DNS_FAILED'));
            }
            $ipv4 = [];
            foreach ($records as $record) {
                $address = $record['ip'] ?? ($record['ipv6'] ?? '');
                if (!$address) continue;
                if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_PRIVATE_HOST'));
                }
                if (isset($record['ip'])) $ipv4[] = $address;
            }
            if (!$ipv4) throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_IPV4_REQUIRED'));

            $temporary = tempnam(sys_get_temp_dir(), 'uafb-');
            if ($temporary === false) throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TEMP_FAILED'));
            $output = fopen($temporary, 'wb');
            if (!$output) {
                @unlink($temporary);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TEMP_OPEN_FAILED'));
            }
            $headers = [];
            $tooLarge = false;
            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => [$host . ':443:' . $ipv4[0]],
                CURLOPT_USERAGENT => 'UA-FlipBook-PDF-Importer/1.0',
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                    $length = strlen($line);
                    if (preg_match('/^HTTP\//i', $line)) $headers = [];
                    elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $headers[strtolower(trim($name))] = trim($value);
                    }
                    return $length;
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($output, $maxBytes, &$tooLarge): int {
                    $current = ftell($output);
                    if ($current === false || $current + strlen($chunk) > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    return fwrite($output, $chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            fclose($output);

            if ($status >= 300 && $status < 400 && !empty($headers['location'])) {
                @unlink($temporary);
                if ($redirect === 3) throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TOO_MANY_REDIRECTS'));
                $next = trim($headers['location']);
                if (str_starts_with($next, '//')) {
                    $next = 'https:' . $next;
                } elseif (str_starts_with($next, '/')) {
                    $next = 'https://' . $host . $next;
                } elseif (!preg_match('#^https://#i', $next)) {
                    $currentParts = parse_url($currentUrl);
                    $currentPath = (string) ($currentParts['path'] ?? '/');
                    if (str_starts_with($next, '?')) {
                        $next = 'https://' . $host . $currentPath . $next;
                    } else {
                        $directory = substr($currentPath, 0, strrpos($currentPath, '/') + 1);
                        $next = 'https://' . $host . $directory . $next;
                    }
                }
                $currentUrl = $next;
                continue;
            }
            if ($tooLarge) {
                @unlink($temporary);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TOO_LARGE'));
            }
            if ($ok === false || $status !== 200) {
                @unlink($temporary);
                throw new \RuntimeException(Text::sprintf('COM_UAFLIPBOOK_IMPORT_DOWNLOAD_FAILED', $status, $curlError));
            }
            $size = (int) filesize($temporary);
            $signature = file_get_contents($temporary, false, null, 0, 5);
            $mime = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
            if ($size < 5 || $size > $maxBytes || $signature !== '%PDF-'
                || !in_array($mime, ['application/pdf', 'application/octet-stream', 'binary/octet-stream'], true)) {
                @unlink($temporary);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_INVALID_PDF'));
            }

            $directory = JPATH_ROOT . '/images/flipbook';
            if (!is_dir($directory) && !Folder::create($directory)) {
                @unlink($temporary);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_FOLDER_FAILED'));
            }
            $urlPath = rawurldecode((string) (parse_url($currentUrl, PHP_URL_PATH) ?: 'catalog.pdf'));
            $baseName = preg_replace('/[^a-zA-Z0-9._-]+/', '-', basename($urlPath));
            $baseName = trim((string) $baseName, '.-_');
            if ($baseName === '' || strtolower(pathinfo($baseName, PATHINFO_EXTENSION)) !== 'pdf') {
                $baseName = ($baseName ?: 'external-catalog') . '.pdf';
            }
            $baseName = substr($baseName, 0, 100);
            $destination = $directory . '/' . substr(hash('sha256', $url), 0, 12) . '-' . $baseName;
            if (!is_file($destination) && !rename($temporary, $destination)) {
                @unlink($temporary);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_SAVE_FAILED'));
            }
            if (is_file($temporary)) @unlink($temporary);
            return 'images/flipbook/' . basename($destination);
        }
        throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_FAILED'));
    }

    private function countPdfs(array $files, array $folders): int
    {
        $found = [];
        $root = realpath(JPATH_ROOT);
        foreach ($files as $file) {
            if (RemotePdf::isRemoteUrl((string) $file)) {
                $found[(string) $file] = true;
                continue;
            }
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
        $previewPage = max(1, min(999, $input->post->getInt('preview_page', 1)));
        $published = $input->post->getInt('published', 1) === 0 ? 0 : 1;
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
        $columnsCount = max(2, min(6, $input->post->getInt('columns_count', 3)));
        $displayMode = $input->post->getCmd('display_mode', 'grid');
        if (!in_array($displayMode, ['grid', 'list', 'magazine'], true)) $displayMode = 'grid';
        $coverCandidates = $this->paths($input->post->getString('cover_file'), true);
        $coverFile = $coverCandidates[0] ?? '';
        if ($coverFile !== '' && !RemotePdf::isRemoteUrl($coverFile)) {
            $rootPath = realpath(JPATH_ROOT);
            $coverReal = realpath(JPATH_ROOT . '/' . $coverFile);
            if (!$coverReal || !$rootPath || !str_starts_with($coverReal, $rootPath . DIRECTORY_SEPARATOR) || !is_file($coverReal) || !is_readable($coverReal)) {
                $coverFile = '';
            }
        }
        if ($coverFile !== '' && !in_array($coverFile, $files, true)) $files[] = $coverFile;
        $files = array_values(array_unique($files));
        $titleMap = json_decode((string) $input->post->get('pdf_titles_json', '', 'RAW'), true);
        if (!is_array($titleMap)) $titleMap = [];
        $cleanTitles = [];
        foreach ($files as $file) {
            $customTitle = trim(strip_tags((string) ($titleMap[$file] ?? '')));
            if ($customTitle !== '') $cleanTitles[$file] = mb_substr($customTitle, 0, 190);
        }

        $keepRemote = $input->post->getInt('external_keep_remote', 0) === 1;
        $externalInput = (string) $input->post->get('external_urls', '', 'RAW');
        $externalUrls = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n]+/', $externalInput) ?: []))));
        foreach ($externalUrls as $externalUrl) {
            try {
                if ($keepRemote) {
                    RemotePdf::validateUrl($externalUrl);
                    $files[] = $externalUrl;
                } else {
                    $files[] = $this->downloadExternalPdf($externalUrl);
                }
            } catch (\Throwable $e) {
                $app->enqueueMessage(Text::sprintf('COM_UAFLIPBOOK_EXTERNAL_IMPORT_FAILED', htmlspecialchars($externalUrl, ENT_QUOTES, 'UTF-8'), $e->getMessage()), 'warning');
            }
        }
        $files = array_values(array_unique($files));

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
            'preview_page' => $previewPage,
            'pdf_titles' => json_encode($cleanTitles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'columns_count' => $columnsCount,
            'display_mode' => $displayMode,
            'cover_file' => $coverFile,
            'published' => $published,
            'indexed_text' => RemotePdf::extractCatalogText($files, $folders, $cleanTitles),
            'modified' => $now,
        ];
        if ($id) {
            $record->id = $id;
            $db->updateObject('#__uaflipbook_catalogs', $record, 'id');
        } else {
            $record->created = $now;
            $db->insertObject('#__uaflipbook_catalogs', $record, 'id');
        }
        // Notify Joomla Smart Search so the PDF text index is refreshed after a catalogue save.
        \Joomla\CMS\Plugin\PluginHelper::importPlugin('content', 'finder');
        $app->triggerEvent('onContentAfterSave', ['com_uaflipbook.catalog', $record, !$id]);
        $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_CATALOG_SAVED'));
        $this->setRedirect('index.php?option=com_uaflipbook');
    }


    private function writeCsvRow($stream, array $row): void
    {
        $safe = array_map(static function ($value): string {
            $value = (string) $value;
            return preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $value) ? "'" . $value : $value;
        }, $row);
        fputcsv($stream, $safe);
    }

    public function exportCsv(): void
    {
        $this->checkToken();
        $this->auth();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->order('id ASC'));
        $catalogs = (array) $db->loadObjectList();
        $app = Factory::getApplication();
        $out = fopen('php://temp', 'w+b');
        if (!$out) throw new \RuntimeException('Cannot create CSV export stream.');
        fwrite($out, "\xEF\xBB\xBF");
        $this->writeCsvRow($out, ['file_id','catalog_id','catalog_action','catalog_title','catalog_description','catalog_published','file_path','file_url','pdf_title','file_published','preview_page','columns_count','display_mode','cover_file']);
        $base = rtrim(\Joomla\CMS\Uri\Uri::root(false), '/') . '/';
        $base = preg_replace('#/administrator/?$#i', '/', $base);
        $base = rtrim($base, '/');
        $assigned = []; $emptyCatalogs = [];
        foreach ($catalogs as $catalog) {
            $files = json_decode((string) $catalog->files, true) ?: [];
            $titles = json_decode((string) ($catalog->pdf_titles ?? ''), true) ?: [];
            $paths = [];
            foreach ($files as $path) $paths[] = (string) $path;
            $folders = json_decode((string) ($catalog->folders ?? ''), true) ?: [];
            foreach ($folders as $folder) {
                $folder = trim(str_replace('\\', '/', (string) $folder), '/');
                $realFolder = realpath(JPATH_ROOT . '/' . $folder);
                $root = realpath(JPATH_ROOT);
                if (!$realFolder || !$root || !str_starts_with($realFolder, $root . DIRECTORY_SEPARATOR) || !is_dir($realFolder)) continue;
                try {
                    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($realFolder, \FilesystemIterator::SKIP_DOTS));
                    foreach ($it as $entry) if ($entry->isFile() && strtolower($entry->getExtension()) === 'pdf') $paths[] = str_replace($root . DIRECTORY_SEPARATOR, '', $entry->getPathname());
                } catch (\Throwable $e) {}
            }
            $paths = array_values(array_unique($paths));
            if (!$paths) $emptyCatalogs[] = $catalog;
            foreach ($paths as $path) {
                $path = ltrim(str_replace('\\', '/', $path), '/');
                if (!isset($assigned[$path])) $assigned[$path] = [];
                $assigned[$path][] = ['catalog'=>$catalog, 'title'=>(string) ($titles[$path] ?? '')];
            }
        }
        $allFiles = []; $root = realpath(JPATH_ROOT);
        if ($root) {
            $excluded = ['administrator','cache','tmp','logs','.git','vendor'];
            try {
                $directory = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
                $filter = new \RecursiveCallbackFilterIterator($directory, static function ($current) use ($root, $excluded): bool {
                    if ($current->isLink()) return false;
                    if ($current->isDir()) {
                        $real = $current->getRealPath();
                        if (!$real || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) return false;
                        $relative = ltrim(substr($real, strlen($root)), DIRECTORY_SEPARATOR);
                        return !in_array(strtolower(explode(DIRECTORY_SEPARATOR, $relative)[0] ?? ''), $excluded, true);
                    }
                    return $current->isFile() && strtolower($current->getExtension()) === 'pdf';
                });
                $it = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::LEAVES_ONLY);
                foreach ($it as $entry) {
                    $real = $entry->getRealPath();
                    if ($real && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) $allFiles[] = str_replace($root . DIRECTORY_SEPARATOR, '', $real);
                }
            } catch (\Throwable $e) {}
        }
        $allFiles = array_values(array_unique(array_merge($allFiles, array_keys($assigned))));
        sort($allFiles, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($allFiles as $path) {
            $url = $base . '/' . implode('/', array_map('rawurlencode', explode('/', $path)));
            if (!empty($assigned[$path])) {
                foreach ($assigned[$path] as $assignment) {
                    $catalog = $assignment['catalog'];
                    $this->writeCsvRow($out, [substr(hash('sha256', $path), 0, 20), (int) $catalog->id, 'update', $catalog->title, $catalog->description, (int) ($catalog->published ?? 1), $path, $url, $assignment['title'], 1, (int) ($catalog->preview_page ?? 1), (int) ($catalog->columns_count ?? 3), (string) ($catalog->display_mode ?? 'grid'), (string) ($catalog->cover_file ?? '')]);
                }
            } else {
                $this->writeCsvRow($out, [substr(hash('sha256', $path), 0, 20), '', 'create', '', '', 0, $path, $url, pathinfo($path, PATHINFO_FILENAME), 0, 1, 3, 'grid', '']);
            }
        }
        foreach ($emptyCatalogs as $catalog) {
            $this->writeCsvRow($out, ['', (int) $catalog->id, 'update', $catalog->title, $catalog->description, (int) ($catalog->published ?? 1), '', '', '', 0, (int) ($catalog->preview_page ?? 1), (int) ($catalog->columns_count ?? 3), (string) ($catalog->display_mode ?? 'grid'), (string) ($catalog->cover_file ?? '')]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        if (!is_string($csv)) throw new \RuntimeException('Cannot read CSV export stream.');
        // Bypass Joomla's HTML document renderer: this endpoint must return only CSV bytes.
        while (ob_get_level() > 0) { ob_end_clean(); }
        if (!headers_sent()) {
            header_remove('Content-Type');
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="ua-flipbook-catalogs.csv"');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . strlen($csv));
        }
        echo $csv;
        $app->close();
    }

    public function importCsv(): void
    {
        $this->checkToken();
        $this->auth();
        $app = Factory::getApplication();
        $upload = $app->getInput()->files->get('csv_file', [], 'array');
        $tmp = (string) ($upload['tmp_name'] ?? '');
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || (int) ($upload['size'] ?? 0) > 5242880) {
            $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_CSV_UPLOAD_ERROR'), 'error');
            $this->setRedirect('index.php?option=com_uaflipbook'); return;
        }
        $handle = fopen($tmp, 'rb');
        if (!$handle) {
            $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_CSV_UPLOAD_ERROR'), 'error');
            $this->setRedirect('index.php?option=com_uaflipbook'); return;
        }
        // Accept comma and semicolon delimiters (localized Excel commonly uses semicolons).
        $sample = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';
        $header = fgetcsv($handle, 0, $delimiter, '"', '');
        if (isset($header[0])) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        if (!$header || !in_array('file_id', $header, true) || !in_array('catalog_action', $header, true) || !in_array('file_path', $header, true)) {
            fclose($handle);
            $app->enqueueMessage(Text::_('COM_UAFLIPBOOK_CSV_FORMAT_ERROR'), 'error');
            $this->setRedirect('index.php?option=com_uaflipbook'); return;
        }
        $rows = [];
        while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if (count($values) === 1 && trim((string) $values[0]) === '') continue;
            $row = [];
            foreach ($header as $i => $key) $row[trim((string) $key)] = (string) ($values[$i] ?? '');
            $rows[] = $row;
        }
        fclose($handle);
        $groups = []; $skipped = 0;
        foreach ($rows as $row) {
            $action = strtolower(trim($row['catalog_action'] ?? ''));
            if (!in_array($action, ['create', 'update', 'none'], true)) { $skipped++; continue; }
            $catalogId = max(0, (int) ($row['catalog_id'] ?? 0));
            $title = trim(strip_tags((string) ($row['catalog_title'] ?? '')));
            if ($action === 'create' && $title === '') { $skipped++; continue; }
            if ($action !== 'create' && $catalogId < 1) { $skipped++; continue; }
            $key = $action === 'create' ? 'new:' . mb_strtolower($title) : 'id:' . $catalogId;
            if (!isset($groups[$key])) $groups[$key] = ['action'=>$action,'id'=>$catalogId,'title'=>$title,'rows'=>[],'meta'=>$row];
            $groups[$key]['rows'][] = $row;
            if ($title !== '') $groups[$key]['title'] = $title;
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $isPro = \UAServer\Component\UAFlipBook\Administrator\Model\License::isPro();
        $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from('#__uaflipbook_catalogs'));
        $catalogCount = (int) $db->loadResult();
        $created = 0; $updated = 0; $assigned = 0;
        foreach ($groups as $group) {
            $existing = null;
            if ($group['action'] !== 'create') {
                $db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->where('id=' . (int) $group['id']));
                $existing = $db->loadObject();
                if (!$existing) { $skipped += count($group['rows']); continue; }
            } elseif (!$isPro && $catalogCount >= 2) {
                $skipped += count($group['rows']);
                continue;
            }
            $meta = $group['meta']; $files = []; $titles = [];
            foreach ($group['rows'] as $row) {
                $path = trim(str_replace('\\', '/', (string) ($row['file_path'] ?? '')));
                if ($path === '' || (string) ($row['file_published'] ?? '1') === '0') continue;
                if (str_contains($path, '..') || str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') { $skipped++; continue; }
                $real = realpath(JPATH_ROOT . '/' . $path); $root = realpath(JPATH_ROOT);
                if (!$real || !$root || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) { $skipped++; continue; }
                if (!empty($row['file_id']) && !preg_match('/^[a-f0-9]{20}$/i', trim((string) $row['file_id']))) { $skipped++; continue; }
                $files[] = $path;
                $custom = trim(strip_tags((string) ($row['pdf_title'] ?? '')));
                if ($custom !== '') $titles[$path] = mb_substr($custom, 0, 190);
                $assigned++;
            }
            $files = array_values(array_unique($files));
            $folders = json_decode((string) ($existing->folders ?? '[]'), true) ?: [];
            $coverCandidates = $this->paths((string) ($meta['cover_file'] ?? ''), true);
            $coverFile = $coverCandidates[0] ?? (string) ($existing->cover_file ?? '');
            if ($coverFile !== '') {
                $rootPath = realpath(JPATH_ROOT);
                $coverReal = realpath(JPATH_ROOT . '/' . $coverFile);
                if (!$coverReal || !$rootPath || !str_starts_with($coverReal, $rootPath . DIRECTORY_SEPARATOR)
                    || !is_file($coverReal) || !is_readable($coverReal)
                    || strtolower(pathinfo($coverReal, PATHINFO_EXTENSION)) !== 'pdf') {
                    $coverFile = '';
                }
            }
            if ($coverFile !== '' && !in_array($coverFile, $files, true)) {
                $files[] = $coverFile;
                $files = array_values(array_unique($files));
            }
            if (!$isPro && $this->countPdfs($files, $folders) > 10) {
                $skipped += count($group['rows']);
                continue;
            }
            $published = $group['action'] === 'none' ? (int) ($existing->published ?? 1) : ((int) ($meta['catalog_published'] ?? '1') === 0 ? 0 : 1);
            $title = $group['action'] === 'none' ? (string) ($existing->title ?? '') : ($group['title'] ?: (string) ($existing->title ?? ''));
            if ($title === '') { $skipped += count($group['rows']); continue; }
            $now = Factory::getDate()->toSql();
            $record = (object) [
                'title' => mb_substr($title, 0, 190),
                'description' => $group['action'] === 'none' ? (string) ($existing->description ?? '') : (trim((string) ($meta['catalog_description'] ?? '')) !== '' ? strip_tags((string) $meta['catalog_description']) : (string) ($existing->description ?? '')),
                'folders' => json_encode($folders, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'files' => json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'preview_page' => $group['action'] === 'none' ? (int) ($existing->preview_page ?? 1) : max(1, min(999, (int) ($meta['preview_page'] ?? $existing->preview_page ?? 1))),
                'pdf_titles' => json_encode($titles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'columns_count' => $group['action'] === 'none' ? (int) ($existing->columns_count ?? 3) : max(2, min(6, (int) ($meta['columns_count'] ?? $existing->columns_count ?? 3))),
                'display_mode' => $group['action'] === 'none' ? (string) ($existing->display_mode ?? 'grid') : (in_array(($meta['display_mode'] ?? ''), ['grid','list','magazine'], true) ? $meta['display_mode'] : (string) ($existing->display_mode ?? 'grid')),
                'cover_file' => $coverFile,
                'published' => $published,
                'modified' => $now,
            ];
            if ($existing) {
                $record->id = (int) $existing->id;
                $db->updateObject('#__uaflipbook_catalogs', $record, 'id');
                $updated++;
            } else {
                $record->created = $now;
                $db->insertObject('#__uaflipbook_catalogs', $record, 'id');
                $catalogCount++;
                $created++;
            }
            \Joomla\CMS\Plugin\PluginHelper::importPlugin('content', 'finder');
            $app->triggerEvent('onContentAfterSave', ['com_uaflipbook.catalog', $record, !$existing]);
        }
        $app->enqueueMessage(Text::sprintf('COM_UAFLIPBOOK_CSV_IMPORT_RESULT', $created, $updated, $assigned, $skipped));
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
            ->where($db->quoteName('type') . '=' . $db->quote('component'));
        $db->setQuery($query);
        $params = json_decode((string) $db->loadResult(), true) ?: [];
        $params['license_email'] = $email;
        $params['license_key'] = $key;
        $update = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . '=' . $db->quote(json_encode($params, JSON_UNESCAPED_UNICODE)))
            ->where($db->quoteName('element') . '=' . $db->quote('com_uaflipbook'))
            ->where($db->quoteName('type') . '=' . $db->quote('component'))
            ;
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
            $query = $db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->where('id=' . (int) $id);
            $db->setQuery($query);
            $deletedItem = $db->loadObject();
            $db->setQuery($db->getQuery(true)->delete('#__uaflipbook_catalogs')->where('id=' . (int) $id))->execute();
            if ($deletedItem) {
                \Joomla\CMS\Plugin\PluginHelper::importPlugin('content', 'finder');
                Factory::getApplication()->triggerEvent('onContentAfterDelete', ['com_uaflipbook.catalog', $deletedItem]);
            }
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
