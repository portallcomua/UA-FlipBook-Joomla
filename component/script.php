<?php
defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

class com_uaflipbookInstallerScript
{
    private const VERSION = '1.2.3';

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
        $tableName = $db->getPrefix() . 'uaflipbook_catalogs';
        $table = $db->quoteName($tableName);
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

        $migrations = [
            'preview_page' => $db->quoteName('preview_page') . ' int unsigned NOT NULL DEFAULT 1',
            'pdf_titles' => $db->quoteName('pdf_titles') . ' mediumtext NULL',
            'columns_count' => $db->quoteName('columns_count') . ' tinyint unsigned NOT NULL DEFAULT 3',
            'display_mode' => $db->quoteName('display_mode') . " varchar(20) NOT NULL DEFAULT 'grid'",
            'cover_file' => $db->quoteName('cover_file') . ' varchar(500) NULL',
        ];
        foreach ($migrations as $column => $definition) {
            $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
            if (!isset($columns[strtolower($column)])) {
                try {
                    $db->setQuery('ALTER TABLE ' . $table . ' ADD ' . $definition)->execute();
                } catch (\Throwable $e) {
                    // Verify below; duplicate-column races are harmless.
                }
            }
            $columns = array_change_key_case($db->getTableColumns($tableName), CASE_LOWER);
            if (!isset($columns[strtolower($column)])) {
                throw new \RuntimeException('UA FlipBook database migration failed: missing ' . $column . '.');
            }
        }
        return true;
    }

    private function syncMenuLabel(): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        // Delete obsolete administrator menu entries through Joomla's table API
        // so the nested-set menu tree stays consistent.
        $legacyQuery = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id') . ' = 1')
            ->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_search%'));
        $db->setQuery($legacyQuery);
        foreach ((array) $db->loadColumn() as $legacyId) {
            $legacyMenu = new \Joomla\CMS\Table\Menu($db);
            if ($legacyMenu->load((int) $legacyId)) {
                $legacyMenu->delete((int) $legacyId);
            }
        }

        // Ensure the correct Smart Search administrator shortcut exists in the Components menu.
        $finderQuery = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_finder'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('client_id') . ' = 1')
            ->where($db->quoteName('enabled') . ' = 1');
        $db->setQuery($finderQuery);
        $finderId = (int) $db->loadResult();

        $componentsQuery = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id') . ' = 1')
            ->where($db->quoteName('menutype') . ' = ' . $db->quote('main'))
            ->where($db->quoteName('alias') . ' = ' . $db->quote('com-components'));
        $db->setQuery($componentsQuery);
        $componentsParentId = (int) $db->loadResult();

        if ($finderId && $componentsParentId) {
            $link = 'index.php?option=com_finder&view=search';
            $existingQuery = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('menutype') . ' = ' . $db->quote('main'))
                ->where($db->quoteName('link') . ' = ' . $db->quote($link));
            $db->setQuery($existingQuery);
            $existingId = (int) $db->loadResult();

            $menu = new \Joomla\CMS\Table\Menu($db);
            if ($existingId && $menu->load($existingId)) {
                $menu->title = 'Розумний пошук';
                $menu->published = 1;
                $menu->access = 0;
                $menu->store();
            } elseif (!$existingId) {
                $menu->menutype = 'main';
                $menu->title = 'Розумний пошук';
                $menu->alias = 'ua-smart-search';
                $menu->path = 'components/ua-smart-search';
                $menu->link = $link;
                $menu->type = 'url';
                $menu->published = 1;
                $menu->parent_id = $componentsParentId;
                $menu->component_id = 0;
                $menu->access = 0;
                $menu->img = 'class:search';
                $menu->browserNav = 0;
                $menu->client_id = 1;
                $menu->home = 0;
                $menu->language = '*';
                $menu->params = '{}';
                $menu->setLocation($componentsParentId, 'last-child');
                $menu->store();
            }
        }

        // Enable native Smart Search and UA FlipBook finder plugin when installed.
        $enablePlugins = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where(
                '('
                . '(' . $db->quoteName('type') . ' = ' . $db->quote('plugin')
                . ' AND ' . $db->quoteName('folder') . ' = ' . $db->quote('content')
                . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('finder') . ')'
                . ' OR '
                . '(' . $db->quoteName('type') . ' = ' . $db->quote('plugin')
                . ' AND ' . $db->quoteName('folder') . ' = ' . $db->quote('finder')
                . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('uaflipbooksearch') . ')'
                . ')'
            );
        $db->setQuery($enablePlugins)->execute();

        $query = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_uaflipbook'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('client_id') . ' = 0');
        $db->setQuery($query);
        $extensionId = (int) $db->loadResult();
        if ($extensionId) {
            $update = $db->getQuery(true)
                ->update($db->quoteName('#__menu'))
                ->set($db->quoteName('title') . ' = ' . $db->quote('UA FlipBook v' . self::VERSION))
                ->set($db->quoteName('alias') . ' = ' . $db->quote('ua-flipbook-v' . str_replace('.', '-', self::VERSION)))
                ->where($db->quoteName('component_id') . ' = ' . $extensionId)
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('link') . ' = ' . $db->quote('index.php?option=com_uaflipbook'));
            $db->setQuery($update)->execute();
        }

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
