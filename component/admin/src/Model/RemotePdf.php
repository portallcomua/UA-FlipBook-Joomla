<?php
namespace UAServer\Component\UAFlipBook\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

/**
 * Safe remote HTTPS PDF helper: SSRF-hardened URL validation, temporary fetch
 * for one-time text indexing (always deleted immediately), and zero-storage
 * streaming proxy so PDF.js covers and viewer avoid CORS errors.
 */
class RemotePdf
{
    public const MAX_STREAM_BYTES = 52428800; // 50 MB
    public const MAX_INDEX_BYTES = 20971520;  // 20 MB
    public const MAX_INDEX_CHARS = 180000;

    public static function isRemoteUrl(string $value): bool
    {
        return (bool) preg_match('#^https://#i', trim($value));
    }

    public static function titleFromUrl(string $url): string
    {
        $path = rawurldecode((string) (parse_url($url, PHP_URL_PATH) ?: ''));
        $base = pathinfo($path, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[-_]+/', ' ', $base));
        return $base !== '' ? $base : 'External PDF';
    }

    public static function catalogProxyUrl(int $catalogId, int $pdfIndex): string
    {
        $siteRoot = rtrim(Uri::root(false), '/');
        $siteRoot = preg_replace('#/administrator$#i', '', $siteRoot);
        return $siteRoot . '/index.php?option=com_uaflipbook&task=display.proxy&id=' . max(1, $catalogId) . '&idx=' . max(0, $pdfIndex);
    }

    public static function adminProxyUrl(string $remoteUrl): string
    {
        $token = Session::getFormToken();
        return 'index.php?option=com_uaflipbook&task=display.proxy&' . $token . '=1&url=' . rawurlencode($remoteUrl);
    }

    public static function validateUrl(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_HTTPS_ONLY'));
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : 443;
        if ($port !== 443) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_HTTPS_ONLY'));
        }
        $host = strtolower(trim((string) $parts['host'], '.'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_PRIVATE_HOST'));
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_IPV4_REQUIRED'));
            }
            $ip = $host;
        } else {
            $records = function_exists('dns_get_record') ? @dns_get_record($host, DNS_A) : false;
            $ips = [];
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip']) && is_string($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    }
                }
            }
            if (!$ips) {
                $resolved = gethostbynamel($host);
                if (is_array($resolved)) {
                    $ips = $resolved;
                }
            }
            if (!$ips) {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_DNS_FAILED'));
            }
            $ip = '';
            foreach ($ips as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    $ip = $candidate;
                    break;
                }
            }
            if ($ip === '') {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_PRIVATE_HOST'));
            }
        }

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_PRIVATE_HOST'));
        }

        return ['url' => $url, 'host' => $host, 'ip' => $ip, 'parts' => $parts];
    }

    public static function normalizeRedirect(string $next, array $parts, string $host): string
    {
        $next = trim($next);
        if (str_starts_with($next, '//')) {
            return 'https:' . $next;
        }
        if (str_starts_with($next, '/')) {
            return 'https://' . $host . $next;
        }
        if (!preg_match('#^https?://#i', $next)) {
            $baseDir = dirname((string) ($parts['path'] ?? '/'));
            return 'https://' . $host . rtrim(str_replace('\\', '/', $baseDir), '/') . '/' . ltrim($next, '/');
        }
        return $next;
    }

    /**
     * Download a remote HTTPS PDF into a temporary file (caller MUST unlink in finally).
     */
    public static function fetchToTemp(string $url, int $maxBytes = self::MAX_STREAM_BYTES): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_CURL_REQUIRED'));
        }
        $currentUrl = trim($url);
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            $meta = self::validateUrl($currentUrl);
            $tmpDir = Factory::getConfig()->get('tmp_path');
            if (!is_string($tmpDir) || !is_dir($tmpDir) || !is_writable($tmpDir)) {
                $tmpDir = sys_get_temp_dir();
            }
            $temp = @tempnam($tmpDir, 'uafb_pdf_');
            if (!$temp) {
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TEMP_FAILED'));
            }
            $handle = @fopen($temp, 'wb');
            if ($handle === false) {
                @unlink($temp);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TEMP_FAILED'));
            }
            $headers = [];
            $tooLarge = false;
            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_USERAGENT => 'UA-FlipBook-Joomla/1.4 (+https://uaserver.pp.ua/)',
                CURLOPT_RESOLVE => [$meta['host'] . ':443:' . $meta['ip']],
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                    $pos = strpos($line, ':');
                    if ($pos !== false) {
                        $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($handle, $maxBytes, &$tooLarge): int {
                    $pos = ftell($handle);
                    if ($pos === false || $pos + strlen($chunk) > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    return fwrite($handle, $chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            fclose($handle);

            if ($status >= 300 && $status < 400 && !empty($headers['location'])) {
                @unlink($temp);
                if ($redirect === 3) {
                    throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TOO_MANY_REDIRECTS'));
                }
                $currentUrl = self::normalizeRedirect($headers['location'], $meta['parts'], $meta['host']);
                continue;
            }
            if ($tooLarge) {
                @unlink($temp);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_TOO_LARGE'));
            }
            if ($ok === false || $status !== 200) {
                @unlink($temp);
                throw new \RuntimeException(Text::sprintf('COM_UAFLIPBOOK_IMPORT_DOWNLOAD_FAILED', $status, $error));
            }
            $size = (int) filesize($temp);
            $sig = file_get_contents($temp, false, null, 0, 5);
            $mime = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
            if ($size < 5 || $size > $maxBytes || $sig !== '%PDF-' || !in_array($mime, ['application/pdf', 'application/octet-stream', 'binary/octet-stream', ''], true)) {
                @unlink($temp);
                throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_INVALID_PDF'));
            }
            return ['path' => $temp, 'finalUrl' => $currentUrl, 'size' => $size];
        }
        throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_IMPORT_FAILED'));
    }

    /**
     * Extract searchable text from local and remote PDFs (remote PDFs are fetched
     * to a temp file and ALWAYS deleted immediately).
     */
    public static function extractCatalogText(array $files, array $folders, array $titles = []): string
    {
        $autoload = JPATH_ADMINISTRATOR . '/components/com_uaflipbook/vendor/autoload.php';
        if (!is_file($autoload)) {
            return '';
        }
        require_once $autoload;
        if (!class_exists(\Smalot\PdfParser\Parser::class)) {
            return '';
        }

        $root = realpath(JPATH_ROOT);
        $items = $files;
        foreach ($folders as $folder) {
            $folder = trim(str_replace('\\', '/', (string) $folder), '/');
            if ($folder === '' || str_contains($folder, '..')) {
                continue;
            }
            $base = realpath(JPATH_ROOT . '/' . $folder);
            if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) {
                continue;
            }
            try {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $entry) {
                    $real = $entry->getRealPath();
                    if ($entry->isFile() && !$entry->isLink() && $real && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && strtolower($entry->getExtension()) === 'pdf') {
                        $items[] = str_replace($root . DIRECTORY_SEPARATOR, '', $real);
                    }
                    if (count($items) >= 500) {
                        break 2;
                    }
                }
            } catch (\Throwable $e) {
                // Skip inaccessible folders.
            }
        }
        $items = array_slice(array_values(array_unique($items)), 0, 500);

        $config = new \Smalot\PdfParser\Config();
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);
        $parser = new \Smalot\PdfParser\Parser([], $config);

        $chunks = [];
        $total = 0;
        foreach ($items as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            $tempFile = '';
            $real = '';
            $title = '';
            try {
                if (self::isRemoteUrl($entry)) {
                    $fetched = self::fetchToTemp($entry, self::MAX_INDEX_BYTES);
                    $tempFile = (string) $fetched['path'];
                    $real = $tempFile;
                    $title = trim((string) ($titles[$entry] ?? self::titleFromUrl($entry)));
                } else {
                    $rel = ltrim(str_replace('\\', '/', $entry), '/');
                    if ($rel === '' || str_contains($rel, '..') || strtolower(pathinfo($rel, PATHINFO_EXTENSION)) !== 'pdf') {
                        continue;
                    }
                    $real = (string) (realpath(JPATH_ROOT . '/' . $rel) ?: '');
                    if ($real === '' || !$root || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) {
                        continue;
                    }
                    if ((int) filesize($real) > self::MAX_INDEX_BYTES) {
                        continue;
                    }
                    $title = trim((string) ($titles[$rel] ?? pathinfo($rel, PATHINFO_FILENAME)));
                }
                $doc = $parser->parseFile($real);
                $content = trim((string) preg_replace('/\s+/u', ' ', (string) $doc->getText()));
                if ($content === '') {
                    continue;
                }
                $chunks[] = ($title !== '' ? $title . '. ' : '') . $content;
                $total += mb_strlen($content);
                if ($total >= self::MAX_INDEX_CHARS) {
                    break;
                }
            } catch (\Throwable $e) {
                // Skip unreadable, oversized, encrypted or malformed PDFs.
            } finally {
                if ($tempFile !== '' && is_file($tempFile)) {
                    @unlink($tempFile);
                }
            }
        }

        return mb_substr(implode("\n", $chunks), 0, self::MAX_INDEX_CHARS);
    }

    /**
     * Stream a remote HTTPS PDF directly to the browser with zero permanent disk usage.
     */
    public static function stream(string $url, bool $cachePublic = false, int $maxBytes = self::MAX_STREAM_BYTES): void
    {
        if (!function_exists('curl_init')) {
            http_response_code(503);
            exit('cURL required.');
        }
        $currentUrl = trim($url);
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            try {
                $meta = self::validateUrl($currentUrl);
            } catch (\Throwable $e) {
                http_response_code(400);
                exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
            $headers = [];
            $sentHeaders = false;
            $bytesSent = 0;
            $prefix = '';
            $invalid = false;
            $tooLarge = false;
            $redirectLoc = '';

            if (ob_get_length()) {
                @ob_end_clean();
            }

            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 45,
                CURLOPT_USERAGENT => 'UA-FlipBook-Joomla/1.4 (+https://uaserver.pp.ua/)',
                CURLOPT_RESOLVE => [$meta['host'] . ':443:' . $meta['ip']],
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers, &$redirectLoc): int {
                    $pos = strpos($line, ':');
                    if ($pos !== false) {
                        $k = strtolower(trim(substr($line, 0, $pos)));
                        $v = trim(substr($line, $pos + 1));
                        $headers[$k] = $v;
                        if ($k === 'location') {
                            $redirectLoc = $v;
                        }
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$sentHeaders, &$bytesSent, &$prefix, &$invalid, &$tooLarge, $maxBytes, $cachePublic, &$headers): int {
                    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                    if ($status >= 300 && $status < 400) {
                        return strlen($chunk);
                    }
                    if ($status !== 200) {
                        return 0;
                    }
                    if ($bytesSent + strlen($chunk) > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    if (!$sentHeaders) {
                        $prefix .= $chunk;
                        if (strlen($prefix) < 5) {
                            return strlen($chunk);
                        }
                        $mime = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
                        if (!str_starts_with($prefix, '%PDF-') || !in_array($mime, ['application/pdf', 'application/octet-stream', 'binary/octet-stream', ''], true)) {
                            $invalid = true;
                            return 0;
                        }
                        http_response_code(200);
                        header('Content-Type: application/pdf');
                        header('X-Content-Type-Options: nosniff');
                        header('Cache-Control: ' . ($cachePublic ? 'public, max-age=3600' : 'private, max-age=600'));
                        if (!empty($headers['content-length']) && ctype_digit((string) $headers['content-length'])) {
                            header('Content-Length: ' . $headers['content-length']);
                        }
                        $sentHeaders = true;
                        echo $prefix;
                        $bytesSent += strlen($prefix);
                        $prefix = '';
                        flush();
                        return strlen($chunk);
                    }
                    echo $chunk;
                    $bytesSent += strlen($chunk);
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($status >= 300 && $status < 400 && $redirectLoc !== '') {
                if ($redirect === 3) {
                    http_response_code(502);
                    exit('Too many redirects.');
                }
                $currentUrl = self::normalizeRedirect($redirectLoc, $meta['parts'], $meta['host']);
                continue;
            }
            if ($sentHeaders) {
                exit;
            }
            if ($tooLarge) {
                http_response_code(413);
                exit('Remote PDF exceeds maximum allowed size.');
            }
            if ($invalid) {
                http_response_code(415);
                exit('Remote file is not a valid PDF.');
            }
            http_response_code(502);
            exit('Could not load remote PDF.');
        }
        http_response_code(502);
        exit('Could not load remote PDF.');
    }
}
