<?php
declare(strict_types=1);

namespace UAServer\Plugin\Content\Uaflipbook\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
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

    /**
     * Supports Joomla 4 legacy GenericEvent and Joomla 5/6 ContentPrepareEvent.
     * Joomla 5+ passes one event object, not the legacy positional arguments.
     */
    public function onContentPrepare($event): void
    {
        if (!is_object($event) || !method_exists($event, 'getArguments')) {
            return;
        }

        $arguments = $event->getArguments();
        if (!is_array($arguments)) {
            return;
        }

        // Joomla 4 uses the legacy numeric order; Joomla 5/6 expose named arguments.
        if (array_is_list($arguments)) {
            $context = (string) ($arguments[0] ?? '');
            $article = $arguments[1] ?? null;
        } else {
            $context = (string) ($arguments['context'] ?? '');
            $article = $arguments['subject'] ?? $arguments['item'] ?? null;
        }

        if (!is_object($article) || !isset($article->text) || !is_string($article->text)
            || stripos($article->text, '{uaflipbook') === false) {
            return;
        }

        $article->text = preg_replace_callback(
            '/\{uaflipbook\s+(?:id\s*=\s*)?(\d+)\s*\}/i',
            static function (array $match): string {
                $id = (int) $match[1];
                if ($id < 1) {
                    return '';
                }

                try {
                    $db = Factory::getContainer()->get(DatabaseInterface::class);
                    $query = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'title', 'published']))
                        ->from($db->quoteName('#__uaflipbook_catalogs'))
                        ->where($db->quoteName('id') . ' = ' . $id)
                        ->where($db->quoteName('published') . ' = 1');
                    $db->setQuery($query);
                    $catalog = $db->loadObject();
                } catch (\Throwable $e) {
                    return '<p class="alert alert-warning">' . htmlspecialchars(Text::_('PLG_CONTENT_UAFLIPBOOK_CATALOG_LOAD_FAILED'), ENT_QUOTES, 'UTF-8') . '</p>';
                }

                if (!$catalog) {
                    return '<p class="alert alert-warning">' . htmlspecialchars(Text::sprintf('PLG_CONTENT_UAFLIPBOOK_CATALOG_NOT_FOUND', $id), ENT_QUOTES, 'UTF-8') . '</p>';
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
