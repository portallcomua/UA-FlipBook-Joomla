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
        if (!$force && is_file($file) && filemtime($file) > time() - 1800) {
            $cached = json_decode((string) @file_get_contents($file), true);
            if (is_array($cached)) return $cached;
        }
        $result = [];
        foreach (['project-config', 'ad'] as $endpoint) {
            try {
                $response = HttpFactory::getHttp()->get(self::BASE . $endpoint . '/' . self::SLUG, ['Accept' => 'application/json'], 3);
                $json = json_decode((string) $response->body, true);
                if ($response->code >= 200 && $response->code < 300 && is_array($json)) {
                    $result = array_merge($result, $json);
                }
            } catch (\Throwable $e) {
                // Continue with the last known project configuration.
            }
        }
        if ($result) {
            @file_put_contents($file, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $result;
        }
        if (is_file($file)) {
            $stale = json_decode((string) @file_get_contents($file), true);
            if (is_array($stale)) return $stale;
        }
        return $result;
    }

    public static function bannerHtml(): string
    {
        $data = self::data();
        // The project-config endpoint always returns project_banner_html (possibly empty).
        // Fall back to the active paid ad returned by /ad/{slug} when no static banner is configured.
        $html = trim((string) ($data['project_banner_html'] ?? ''));
        if ($html === '') $html = trim((string) ($data['banner_html'] ?? ''));
        if ($html === '') $html = trim((string) ($data['html'] ?? ''));
        return self::sanitizeBannerHtml($html);
    }


    private static function sanitizeBannerHtml(string $html): string
    {
        if ($html === '' || !class_exists('DOMDocument')) {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8"><div id="uafb-banner-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return '';
        }

        $root = $dom->getElementById('uafb-banner-root');
        if (!$root) {
            return '';
        }

        $allowedTags = ['a', 'div', 'span', 'p', 'strong', 'b', 'em', 'i', 'img', 'small'];
        $allowedAttributes = ['href', 'src', 'alt', 'title', 'class', 'target', 'rel', 'width', 'height'];
        $sanitize = static function (\DOMNode $node) use (&$sanitize, $allowedTags, $allowedAttributes): void {
            for ($child = $node->firstChild; $child !== null; ) {
                $next = $child->nextSibling;
                if ($child instanceof \DOMElement) {
                    $tag = strtolower($child->tagName);
                    if (!in_array($tag, $allowedTags, true)) {
                        while ($child->firstChild) {
                            $node->insertBefore($child->firstChild, $child);
                        }
                        $node->removeChild($child);
                    } else {
                        $remove = [];
                        foreach ($child->attributes as $attribute) {
                            $name = strtolower($attribute->name);
                            $value = trim($attribute->value);
                            if (!in_array($name, $allowedAttributes, true)) {
                                $remove[] = $name;
                                continue;
                            }
                            if ($name === 'href' || $name === 'src') {
                                $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
                                $valid = $name === 'href' ? ['', 'http', 'https', 'mailto'] : ['http', 'https'];
                                if (!in_array($scheme, $valid, true) || str_starts_with($value, '//')) {
                                    $remove[] = $name;
                                }
                            }
                        }
                        foreach ($remove as $name) {
                            $child->removeAttribute($name);
                        }
                        if ($tag === 'a' && strtolower($child->getAttribute('target')) === '_blank') {
                            $child->setAttribute('rel', 'noopener noreferrer');
                        }
                        $sanitize($child);
                    }
                } elseif (!($child instanceof \DOMText)) {
                    $node->removeChild($child);
                }
                $child = $next;
            }
        };

        $sanitize($root);
        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }
        return $output;
    }

    public static function allProjectsUrl(): string
    {
        $data = self::data();
        $url = (string) ($data['all_projects_url'] ?? 'https://uaserver.pp.ua/');
        return str_starts_with(strtolower($url), 'https://') ? $url : 'https://uaserver.pp.ua/';
    }
}
