<?php
namespace UAServer\Component\UAFlipBook\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Uri\Uri;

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
        if (!is_file($file) || filemtime($file) < time() - $ttl) return [];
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
        $cached = $force ? [] : self::readCache($cacheName, 1800);
        if ($cached) return $cached;

        try {
            $url = self::API . '/service?' . http_build_query(['service' => self::SERVICE, 'locale' => $locale]);
            $response = HttpFactory::getHttp()->get($url, ['Accept' => 'application/json'], 4);
            $data = json_decode((string) $response->body, true);
            if ($response->code >= 200 && $response->code < 300 && is_array($data)) {
                return self::writeCache($cacheName, $data);
            }
        } catch (\Throwable $e) {
            // Do not reuse another locale's price if the localized endpoint is unavailable.
        }
        return $cached;
    }

    public static function status(bool $force = false): array
    {
        $credentials = self::credentials();
        $domain = strtolower((string) parse_url(Uri::root(), PHP_URL_HOST));
        $domain = preg_replace('/^www\./', '', $domain);
        $cacheId = substr(hash('sha256', $credentials['email'] . '|' . $credentials['key'] . '|' . $domain), 0, 16);
        $cacheName = 'license-' . $cacheId;
        $cached = $force ? [] : self::readCache($cacheName, 1800);
        if ($cached) return $cached;

        try {
            // UPB Freemius exposes POST /license/status and supports email, domain or license_key.
            $query = ['service' => self::SERVICE];
            // Email + normalized domain allow Pay Box domain whitelist checks.
            // Use a legacy key only when no administrator email is available.
            if ($credentials['email'] !== '') {
                $query['email'] = $credentials['email'];
                $query['domain'] = $domain;
            } elseif ($credentials['key'] !== '') {
                $query['license_key'] = $credentials['key'];
            } else {
                $query['domain'] = $domain;
            }
            $response = HttpFactory::getHttp()->post(
                self::API . '/license/status',
                $query,
                ['Accept' => 'application/json'],
                5
            );
            $data = json_decode((string) $response->body, true);

            if ($response->code >= 200 && $response->code < 300 && is_array($data)) {
                $environment = strtolower(trim((string) ($data['environment'] ?? 'production')));
                $allowed = ['', '0', 'production', 'live', 'whitelist', 'manual', 'gift', 'privat_konvert', 'privat'];
                $state = strtolower((string) ($data['state'] ?? $data['status'] ?? ''));
                $specialEnvironment = in_array($environment, ['whitelist', 'manual', 'gift', 'privat_konvert', 'privat'], true);
                $activeState = in_array($state, ['active', 'valid', 'paid', 'premium', 'unlimited', 'expiring', 'whitelist', 'manual', 'gift', 'privat_konvert'], true);
                $valid = in_array($environment, $allowed, true)
                    && (!empty($data['premium']) || !empty($data['valid']) || $activeState || $specialEnvironment);

                return self::writeCache($cacheName, [
                    'valid' => $valid,
                    'status' => $state ?: ($valid ? 'active' : 'free'),
                    'environment' => $environment,
                    'email' => $credentials['email'],
                    'domain' => $domain,
                    'checked' => time(),
                ]);
            }
        } catch (\Throwable $e) {
            // Keep the last verified PRO state during a temporary network/API outage.
        }

        // A verified license remains valid for 30 days without a successful refresh.
        $file = self::cacheFile($cacheName);
        if (is_file($file) && filemtime($file) > time() - 30 * 86400) {
            $stale = json_decode((string) @file_get_contents($file), true);
            if (is_array($stale) && !empty($stale['valid'])) return $stale;
        }
        return ['valid' => false, 'status' => 'unverified', 'checked' => time()];
    }

    public static function isPro(): bool
    {
        return !empty(self::status()['valid']);
    }

    private static function safeUrl(string $url): string
    {
        return str_starts_with(strtolower($url), 'https://') ? $url : '';
    }

    public static function checkoutUrl(): string
    {
        $service = self::serviceData();
        $url = self::safeUrl((string) ($service['checkout_url'] ?? $service['url'] ?? ''));
        if ($url === '') return '';
        $credentials = self::credentials();
        $uri = Uri::getInstance($url);
        if ($credentials['email'] !== '') {
            $uri->setVar('user_email', $credentials['email']);
            $uri->setVar('readonly_user', 'true');
        }
        $uri->setVar('cancel_url', Uri::base() . 'index.php?option=com_uaflipbook');
        return self::safeUrl($uri->toString());
    }

    public static function privatUrl(): string
    {
        $service = self::serviceData();
        return !empty($service['privat_enabled']) ? self::safeUrl((string) ($service['privat_url'] ?? '')) : '';
    }

    public static function price(): string
    {
        return (string) (self::serviceData()['price'] ?? '');
    }
}
