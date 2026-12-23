<?php
namespace UAServer\Component\UAFlipBook\Administrator\Model;
defined('_JEXEC') or die;
use Joomla\CMS\Http\HttpFactory;

final class Project
{
    private const BASE = 'https://uaserver.pp.ua/wp-json/uapm/v1/';
    private const SLUG = 'ua-flipbook-joomla';

    public static function data(bool $force = false): array
    {
        $file = JPATH_CACHE . '/uaflipbook-project-config.json';
        if (!$force && is_file($file) && filemtime($file) > time() - 300) {
            $cached = json_decode((string) @file_get_contents($file), true);
            if (is_array($cached)) return $cached;
        }
        $result = [];
        foreach (['project-config', 'ad'] as $endpoint) {
            try {
                $response = HttpFactory::getHttp()->get(self::BASE . $endpoint . '/' . self::SLUG, ['Accept' => 'application/json'], 8);
                $json = json_decode((string) $response->body, true);
                if ($response->code >= 200 && $response->code < 300 && is_array($json)) {
                    $result = array_merge($result, $json);
                }
            } catch (\Throwable $e) {
                // Continue with the last known project configuration.
            }
        }
        if ($result) @file_put_contents($file, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $result;
    }

    public static function bannerHtml(): string
    {
        $data = self::data();
        $html = (string) ($data['project_banner_html'] ?? $data['banner_html'] ?? $data['html'] ?? '');
        return strip_tags($html, '<a><div><span><p><strong><b><em><i><img><small>');
    }

    public static function allProjectsUrl(): string
    {
        $data = self::data();
        $url = (string) ($data['all_projects_url'] ?? 'https://uaserver.pp.ua/');
        return str_starts_with(strtolower($url), 'https://') ? $url : 'https://uaserver.pp.ua/';
    }
}
