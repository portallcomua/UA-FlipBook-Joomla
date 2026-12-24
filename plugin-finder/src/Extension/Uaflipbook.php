<?php
namespace UAServer\Plugin\Finder\Uaflipbook\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Finder as FinderEvent;
use Joomla\Component\Finder\Administrator\Indexer\Adapter;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\QueryInterface;
use Joomla\Event\SubscriberInterface;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

final class Uaflipbook extends Adapter implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $context = 'uaflipbooksearch';
    protected $extension = 'com_uaflipbook';
    protected $layout = 'catalog';
    protected $type_title = 'PDF Catalog';
    protected $table = '#__uaflipbook_catalogs';
    protected $state_field = 'published';
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return array_merge(parent::getSubscribedEvents(), [
            'onFinderAfterSave' => 'onFinderAfterSave',
            'onFinderAfterDelete' => 'onFinderAfterDelete',
        ]);
    }

    public function onFinderAfterSave(FinderEvent\AfterSaveEvent $event): void
    {
        if ($event->getContext() === 'com_uaflipbook.catalog') {
            $this->reindex((int) $event->getItem()->id);
        }
    }

    public function onFinderAfterDelete(FinderEvent\AfterDeleteEvent $event): void
    {
        if ($event->getContext() === 'com_uaflipbook.catalog') {
            $this->remove((int) $event->getItem()->id);
        }
    }

    protected function setup()
    {
        $autoload = JPATH_ADMINISTRATOR . '/components/com_uaflipbook/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new \RuntimeException('UA FlipBook PDF parser is missing. Update the component package.');
        }
        require_once $autoload;
        return true;
    }

    protected function getListQuery($query = null)
    {
        $db = $this->getDatabase();
        $query = $query instanceof QueryInterface ? $query : $db->createQuery();
        $query->select([
            $db->quoteName('a.id', 'id'),
            $db->quoteName('a.title', 'title'),
            $db->quoteName('a.description', 'summary'),
            '1 AS ' . $db->quoteName('state'),
        ])->from($db->quoteName($this->table, 'a'));
        return $query;
    }

    protected function getStateQuery()
    {
        $db = $this->getDatabase();
        return $db->createQuery()
            ->select([$db->quoteName('a.id', 'id'), '1 AS ' . $db->quoteName('state')])
            ->from($db->quoteName($this->table, 'a'));
    }

    protected function translateState($item, $category = null)
    {
        return 1;
    }

    protected function index(Result $item)
    {
        if (!ComponentHelper::isEnabled($this->extension)) {
            return;
        }

        $db = $this->getDatabase();

        // Self-heal older installations where the component update did not run its schema migration.
        $tableName = $db->getPrefix() . 'uaflipbook_catalogs';
        $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
        if (!isset($columns['pdf_titles'])) {
            try {
                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName($tableName)
                    . ' ADD ' . $db->quoteName('pdf_titles') . ' mediumtext NULL'
                )->execute();
            } catch (\Throwable $e) {
                // Re-read below: another request may have added the column concurrently.
            }
            $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
        }
        $hasPdfTitles = isset($columns['pdf_titles']);

        $select = [
            $db->quoteName('files'),
            $db->quoteName('folders'),
            $db->quoteName('description'),
        ];
        if ($hasPdfTitles) {
            $select[] = $db->quoteName('pdf_titles');
        }
        $query = $db->getQuery(true)
            ->select($select)
            ->from($db->quoteName($this->table))
            ->where($db->quoteName('id') . ' = ' . (int) $item->id);
        $db->setQuery($query);
        $record = $db->loadObject();
        if (!$record) return;

        $files = json_decode((string) $record->files, true) ?: [];
        $folders = json_decode((string) ($record->folders ?? ''), true) ?: [];
        $titles = json_decode((string) ($record->pdf_titles ?? ''), true) ?: [];
        $root = realpath(JPATH_ROOT);
        foreach ($folders as $folder) {
            $folder = trim(str_replace('\\', '/', (string) $folder), '/');
            if ($folder === '' || str_contains($folder, '..')) continue;
            $base = realpath(JPATH_ROOT . '/' . $folder);
            if (!$base || !$root || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) continue;
            try {
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $entry) {
                    $real = $entry->getRealPath();
                    if ($entry->isFile() && !$entry->isLink() && $real && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && strtolower($entry->getExtension()) === 'pdf') {
                        $files[] = str_replace($root . DIRECTORY_SEPARATOR, '', $real);
                    }
                    if (count($files) >= 500) break 2;
                }
            } catch (\Throwable $e) {
                // Skip inaccessible folders.
            }
        }
        $files = array_slice(array_values(array_unique($files)), 0, 500);
        $config = new Config();
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);
        $parser = new Parser([], $config);
        $text = [];
        $total = 0;

        foreach ($files as $relative) {
            $relative = ltrim(str_replace('\\', '/', (string) $relative), '/');
            if ($relative === '' || str_contains($relative, '..') || strtolower(pathinfo($relative, PATHINFO_EXTENSION)) !== 'pdf') continue;
            $real = realpath(JPATH_ROOT . '/' . $relative);
            if (!$real || !$root || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) continue;
            try {
                $document = $parser->parseFile($real);
                $content = trim(preg_replace('/\s+/u', ' ', (string) $document->getText()));
                if ($content === '') continue;
                $title = trim((string) ($titles[$relative] ?? pathinfo($relative, PATHINFO_FILENAME)));
                $text[] = $title . '. ' . $content;
                $total += mb_strlen($content);
                if ($total >= 180000) break;
            } catch (\Throwable $e) {
                // A malformed or encrypted PDF must not abort indexing of other documents.
            }
        }

        $item->url = $this->getUrl($item->id, $this->extension, $this->layout);
        $item->route = $item->url;
        $item->access = 1;
        $item->state = 1;
        $item->summary = trim(strip_tags((string) $record->description)) . ' ' . implode("\n", $text);
        $item->summary = mb_substr($item->summary, 0, 200000);
        $item->addTaxonomy('Type', $this->type_title);
        Helper::getContentExtras($item);
        $this->indexer->index($item);
    }
}
