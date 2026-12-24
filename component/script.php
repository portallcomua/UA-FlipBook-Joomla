<?php
defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

class com_uaflipbookInstallerScript
{
    private const VERSION = '1.2.2';

    public function install(InstallerAdapter $adapter): bool
    {
        return $this->schema() && $this->syncMenuLabel();
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return $this->schema() && $this->syncMenuLabel();
    }

    private function schema(): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $table = $db->quoteName($db->getPrefix() . 'uaflipbook_catalogs');
        $sql = 'CREATE TABLE IF NOT EXISTS ' . $table . ' (
            ' . $db->quoteName('id') . ' int unsigned NOT NULL AUTO_INCREMENT,
            ' . $db->quoteName('title') . ' varchar(190) NOT NULL,
            ' . $db->quoteName('description') . ' text NULL,
            ' . $db->quoteName('folders') . ' mediumtext NOT NULL,
            ' . $db->quoteName('files') . ' mediumtext NOT NULL,
            ' . $db->quoteName('preview_page') . ' int unsigned NOT NULL DEFAULT 1,
            ' . $db->quoteName('pdf_titles') . ' mediumtext NULL,
            ' . $db->quoteName('columns_count') . ' tinyint unsigned NOT NULL DEFAULT 3,
            ' . $db->quoteName('display_mode') . ' varchar(20) NOT NULL DEFAULT ' . $db->quote('grid') . ',
            ' . $db->quoteName('cover_file') . ' varchar(500) NULL,
            ' . $db->quoteName('created') . ' datetime NOT NULL,
            ' . $db->quoteName('modified') . ' datetime NOT NULL,
            PRIMARY KEY (' . $db->quoteName('id') . ')
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $db->setQuery($sql)->execute();
        $columns = array_change_key_case($db->getTableColumns($db->getPrefix() . 'uaflipbook_catalogs'), CASE_LOWER);
        $migrations = [
            'preview_page' => $db->quoteName('preview_page') . ' int unsigned NOT NULL DEFAULT 1',
            'pdf_titles' => $db->quoteName('pdf_titles') . ' mediumtext NULL',
            'columns_count' => $db->quoteName('columns_count') . ' tinyint unsigned NOT NULL DEFAULT 3',
            'display_mode' => $db->quoteName('display_mode') . " varchar(20) NOT NULL DEFAULT 'grid'",
            'cover_file' => $db->quoteName('cover_file') . ' varchar(500) NULL',
        ];
        foreach ($migrations as $column => $definition) {
            if (!isset($columns[strtolower($column)])) {
                try {
                    $db->setQuery('ALTER TABLE ' . $table . ' ADD ' . $definition)->execute();
                } catch (\Throwable $e) {
                    // Recheck in case a concurrent request added the column.
                }
                $columns = array_change_key_case($db->getTableColumns($db->getPrefix() . 'uaflipbook_catalogs'), CASE_LOWER);
            }
            if (!isset($columns[strtolower($column)])) {
                throw new \RuntimeException('UA FlipBook database migration failed: ' . $column . ' column is missing.');
            }
        }
        return true;
    }

    private function syncMenuLabel(): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_uaflipbook'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('client_id') . ' = 0');
        $db->setQuery($query);
        $extensionId = (int) $db->loadResult();
        if (!$extensionId) {
            return true;
        }

        $update = $db->getQuery(true)
            ->update($db->quoteName('#__menu'))
            ->set($db->quoteName('title') . ' = ' . $db->quote('UA FlipBook v' . self::VERSION))
            ->set($db->quoteName('alias') . ' = ' . $db->quote('ua-flipbook-v' . str_replace('.', '-', self::VERSION)))
            ->where($db->quoteName('component_id') . ' = ' . $extensionId)
            ->where($db->quoteName('client_id') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('link') . ' = ' . $db->quote('index.php?option=com_uaflipbook'));
        $db->setQuery($update)->execute();

        // Remove the obsolete Joomla administrator menu entry that still points to removed com_search.
        $removeLegacySearch = $db->getQuery(true)
            ->delete($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id') . ' = 1')
            ->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_search%'));
        $db->setQuery($removeLegacySearch)->execute();

        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if (in_array($type, ['install', 'update', 'discover_install'], true)) {
            $cacheFile = JPATH_ADMINISTRATOR . '/cache/autoload_psr4.php';
            if (is_file($cacheFile)) {
                @unlink($cacheFile);
            }
        }
        return true;
    }
}
