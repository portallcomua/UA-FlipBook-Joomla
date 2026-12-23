<?php
namespace UAServer\Plugin\Content\Uaflipbook\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;

final class Uaflipbook extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'onContentPrepare'];
    }

    public function onContentPrepare(string $context, &$article, &$params, int $page = 0): void
    {
        if (!is_object($article) || !isset($article->text) || !is_string($article->text)
            || !str_contains($article->text, '{uaflipbook')) {
            return;
        }

        $article->text = preg_replace_callback(
            '/\{uaflipbook\s+(?:id\s*=\s*)?(\d+)\s*\}/i',
            function (array $match): string {
                $id = (int) $match[1];
                if ($id < 1) {
                    return '';
                }

                try {
                    $db = Factory::getContainer()->get(DatabaseInterface::class);
                    $query = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'title']))
                        ->from($db->quoteName('#__uaflipbook_catalogs'))
                        ->where($db->quoteName('id') . ' = ' . $id);
                    $db->setQuery($query);
                    $catalog = $db->loadObject();
                } catch (\Throwable $e) {
                    return '';
                }

                if (!$catalog) {
                    return '<p class="alert alert-warning">UA FlipBook: catalog ' . $id . ' was not found.</p>';
                }

                $src = Uri::root() . 'index.php?option=com_uaflipbook&view=catalog&id=' . $id . '&tmpl=component';
                $title = htmlspecialchars((string) $catalog->title, ENT_QUOTES, 'UTF-8');
                $url = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');

                return '<div class="uaflipbook-embed" style="width:100%;max-width:100%;margin:1.5rem 0;">'
                    . '<iframe src="' . $url . '" title="' . $title . '" loading="lazy" '
                    . 'style="display:block;width:100%;height:780px;border:0;" '
                    . 'allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>'
                    . '</div>';
            },
            $article->text
        ) ?? $article->text;
    }
}
