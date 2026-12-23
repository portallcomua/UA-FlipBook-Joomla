<?php
namespace UAServer\Component\UAFlipBook\Administrator\Model;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Component\ComponentHelper;

final class License
{
    private const API = 'https://uaserver.pp.ua/wp-json/upb/v1';
    private const SERVICE = 'ua-flipbook-joomla';

    private static function cacheFile(string $name): string
    {
        return JPATH_CACHE . '/uaflipbook-' . $name . '.json';
    }

    private static function readCache(string $name, int $ttl): array
    {
        $file = self::cacheFile($name);
        if (!is_file($file) || filemtime($file) < time() - $ttl) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private static function writeCache(string $name, array $data): array
    {
        @file_put_contents(self::cacheFile($name), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $data;
    }

    public static function credentials(): array
    {
        $params = ComponentHelper::getParams('com_uaflipbook');
        $identity = Factory::getApplication()->getIdentity();
        return [
            'email' => strtolower(trim((string) $params->get('license_email', $identity->email ?? ''))),
            'key' => trim((string) $params->get('license_key', '')),
        ];
    }

    public static function serviceData(bool $force = false): array
    {
        $locale = str_starts_with(strtolower(Factory::getLanguage()->getTag()), 'uk') ? 'uk_UA' : 'en_US';
        $cacheName = 'service-' . strtolower($locale);
        $cached = $force ? [] : self::readCache($cacheName, 300);
        if ($cached) {
            return $cached;
        }
        try {
            $response = HttpFactory::getHttp()->get(
                self::API . '/service?' . http_build_query(['service' => self::SERVICE, 'locale' => $locale]),
                ['Accept' => 'application/json'],
                10
            );
            $data = json_decode((string) $response->body, true);
            if ($response->code >= 200 && $response->code < 300 && is_array($data)) {
                return self::writeCache($cacheName, $data);
            }
        } catch (\Throwable $e) {
            // A previously cached localized response is safer than showing the wrong currency.
        }
        return $cached;
    }

    public static function status(bool $force = false): array
    {
        $credentials = self::credentials();
        $host = strtolower((string) parse_url(Uri::root(), PHP_URL_HOST));
        $domain = preg_replace('/^www\./', '', $host);
        $cacheId = substr(hash('sha256', $credentials['email'] . '|' . $credentials['key'] . '|' . $domain), 0, 16);
        $cacheName = 'license-' . $cacheId;
        $cached = $force ? [] : self::readCache($cacheName, 300);
        if ($cached) {
            return $cached;
        }

        try {
            $payload = [
                'service' => self::SERVICE,
                'email' => $credentials['email'],
                'license_key' => $credentials['key'],
                'key' => $credentials['key'],
                'domain' => $domain,
            ];
            $response = HttpFactory::getHttp()->post(
                self::API . '/status?' . http_build_query($payload),
                ['Accept' => 'application/json'],
                ['Accept' => 'application/json'],
                12
            );
            $data = json_decode((string) $response->body, true);
            if ($response->code >= 200 && $response->code < 300 && is_array($data)) {
                $environment = strtolower(trim((string) ($data['environment'] ?? 'production')));
                $allowed = ['', '0', 'production', 'live', 'whitelist', 'manual', 'gift', 'privat_konvert', 'privat'];
                $state = strtolower((string) ($data['status'] ?? $data['state'] ?? ''));
                $activeState = in_array($state, ['active', 'valid', 'paid', 'premium', 'whitelist', 'manual', 'gift', 'privat_konvert'], true);
                $specialEnvironment = in_array($environment, ['whitelist', 'manual', 'gift', 'privat_konvert', 'privat'], true);\n                $valid = in_array($environment, $allowed, true)\n                    && (!empty($data['valid']) || !empty($data['premium']) || $activeState || $specialEnvironment);
                return self::writeCache($cacheName, [
                    'valid' => $valid,
                    'status' => $state ?: ($valid ? 'active' : 'free'),
                    'environment' => $environment,
                    'email' => $credentials['email'],
                    'checked' => time(),
                ]);
            }
        } catch (\Throwable $e) {
            // Keep a previously verified license during a temporary API outage.
        }

        $file = self::cacheFile($cacheName);
        if (is_file($file)) {
            $stale = json_decode((string) @file_get_contents($file), true);
            if (is_array($stale) && !empty($stale['valid']) && filemtime($file) > time() - 30 * 86400) {
                return $stale;
            }
        }
        return ['valid' => false, 'status' => 'unverified', 'checked' => time()];
    }

    public static function isPro(): bool
    {
        return !empty(self::status()['valid']);
    }

    public static function checkoutUrl(): string
    {
        $service = self::serviceData();
        $url = (string) ($service['checkout_url'] ?? '');
        return self::safeUrl($url);
    }

    public static function privatUrl(): string
    {
        $service = self::serviceData();
        return !empty($service['privat_enabled']) ? self::safeUrl((string) ($service['privat_url'] ?? '')) : '';
    }

    private static function safeUrl(string $url): string
    {
        return str_starts_with(strtolower($url), 'https://') ? $url : '';
    }

    public static function price(): string
    {
        return (string) (self::serviceData()['price'] ?? '');
    }
}
