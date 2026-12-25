<?php
defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

class com_uaflipbookInstallerScript
{
    private const VERSION = '1.3.1';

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
            ' . $db->quoteName('published') . ' tinyint(1) NOT NULL DEFAULT 1,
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
            'published' => $db->quoteName('published') . ' tinyint(1) NOT NULL DEFAULT 1',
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
        // Menu maintenance is deliberately best-effort: it must never block a
        // component install/update or remove administrator menu entries.
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select('extension_id')
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_finder'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'));
            $db->setQuery($query);
            $finderId = (int) $db->loadResult();
            if (!$finderId) {
                return true;
            }

            $link = 'index.php?option=com_finder';
            $query = $db->getQuery(true)
                ->select('id')
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('menutype') . ' = ' . $db->quote('main'))
                ->where('(' . $db->quoteName('alias') . ' = ' . $db->quote('ua-smart-search')
                    . ' OR ' . $db->quoteName('link') . ' = ' . $db->quote($link) . ')')
                ->order($db->quoteName('id') . ' ASC');
            $db->setQuery($query, 0, 1);
            $menuId = (int) $db->loadResult();

            $menu = new \Joomla\CMS\Table\Menu($db);
            if ($menuId && $menu->load($menuId)) {
                // Update only the translatable label; preserve the administrator's
                // menu placement, access, publication and other custom settings.
                if ($menu->title !== 'COM_UAFLIPBOOK_SMART_SEARCH_MENU') {
                    $menu->title = 'COM_UAFLIPBOOK_SMART_SEARCH_MENU';
                    $menu->store();
                }
                return true;
            }

            $query = $db->getQuery(true)
                ->select('id')
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('menutype') . ' = ' . $db->quote('main'))
                ->where('(' . $db->quoteName('alias') . ' = ' . $db->quote('com-components')
                    . ' OR ' . $db->quoteName('title') . ' = ' . $db->quote('Components') . ')')
                ->order($db->quoteName('id') . ' ASC');
            $db->setQuery($query, 0, 1);
            $parentId = (int) $db->loadResult();
            if (!$parentId) {
                return true;
            }

            $menu->menutype = 'main';
            $menu->client_id = 1;
            $menu->parent_id = $parentId;
            $menu->home = 0;
            $menu->img = 'class:search';
            $menu->browserNav = 0;
            $menu->params = '{}';
            $menu->title = 'COM_UAFLIPBOOK_SMART_SEARCH_MENU';
            $menu->alias = 'ua-smart-search';
            $menu->link = $link;
            $menu->type = 'component';
            $menu->component_id = $finderId;
            $menu->published = 1;
            $menu->access = 1;
            $menu->language = '*';
            $menu->setLocation($parentId, 'last-child');
            $menu->store();
        } catch (\Throwable $e) {
            // Search menu creation is optional and must not fail an update.
        }

        return true;
    }

    private function ensureSchema(): void
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $table = $db->getPrefix() . 'uaflipbook_catalogs';
            $columns = array_change_key_case($db->getTableColumns($table), CASE_LOWER);
            if (!isset($columns['indexed_text'])) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' ADD COLUMN ' . $db->quoteName('indexed_text') . ' longtext NULL AFTER ' . $db->quoteName('published'))->execute();
            }
        } catch (\Throwable $e) {
            // Schema migration must not break update if column already exists or table is not yet created.
        }
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if (!in_array($type, ['install', 'update', 'discover_install'], true)) {
            return true;
        }

        $this->ensureSchema();
        if (!$this->installBundledPlugins()) {
            return false;
        }

        if (!$this->syncMenuLabel()) {
            return false;
        }

        $cacheFile = JPATH_ADMINISTRATOR . '/cache/autoload_psr4.php';
        if (is_file($cacheFile)) {
            @unlink($cacheFile);
        }

        return true;
    }

    /**
     * Install or update the companion plugins bundled inside the component ZIP.
     * This makes the component the single update entry point in Joomla.
     */
    private function installBundledPlugins(): bool
    {
        $packageDirectory = JPATH_ADMINISTRATOR . '/components/com_uaflipbook/packages';
        $bundles = [
            ['file' => 'plg_content_uaflipbook.zip', 'element' => 'uaflipbook', 'folder' => 'content'],
            ['file' => 'plg_finder_uaflipbooksearch.zip', 'element' => 'uaflipbooksearch', 'folder' => 'finder'],
        ];

        foreach ($bundles as $bundle) {
            $packageFile = $packageDirectory . '/' . $bundle['file'];
            if (!is_file($packageFile) || !is_readable($packageFile)) {
                throw new \RuntimeException('Bundled UA FlipBook plugin package is missing: ' . $bundle['file']);
            }

            $temporaryPackageFile = Factory::getConfig()->get('tmp_path') . '/ua-flipbook-' . bin2hex(random_bytes(8)) . '.zip';
            if (!copy($packageFile, $temporaryPackageFile)) {
                throw new \RuntimeException('Could not stage bundled UA FlipBook plugin: ' . $bundle['file']);
            }

            $package = InstallerHelper::unpack($temporaryPackageFile, true);
            if (!is_array($package) || empty($package['dir']) || empty($package['extractdir']) || ($package['type'] ?? '') !== 'plugin') {
                @unlink($temporaryPackageFile);
                throw new \RuntimeException('Could not unpack bundled UA FlipBook plugin: ' . $bundle['file']);
            }

            try {
                $db = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->getQuery(true)
                    ->select($db->quoteName('extension_id'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($bundle['folder']))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($bundle['element']))
                    ->where($db->quoteName('client_id') . ' = 0');
                $db->setQuery($query);
                $extensionId = (int) $db->loadResult();

                $installer = new Installer();
                $installer->setDatabase($db);
                $installed = $extensionId
                    ? $installer->update($package['dir'])
                    : $installer->install($package['dir']);

                if (!$installed) {
                    throw new \RuntimeException('Joomla could not install/update bundled plugin: ' . $bundle['element'] . '. ' . (string) $installer->message);
                }

                $query = $db->getQuery(true)
                    ->select($db->quoteName('extension_id'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($bundle['folder']))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($bundle['element']))
                    ->where($db->quoteName('client_id') . ' = 0');
                $db->setQuery($query);
                $installedExtensionId = (int) $db->loadResult();

                if ($installedExtensionId) {
                    $query = $db->getQuery(true)
                        ->delete($db->quoteName('#__update_sites_extensions'))
                        ->where($db->quoteName('extension_id') . ' = ' . $installedExtensionId);
                    $db->setQuery($query)->execute();

                    $query = $db->getQuery(true)
                        ->delete($db->quoteName('#__updates'))
                        ->where($db->quoteName('extension_id') . ' = ' . $installedExtensionId);
                    $db->setQuery($query)->execute();
                }

            } finally {
                InstallerHelper::cleanupInstall($temporaryPackageFile, $package['extractdir']);
            }
        }

        return true;
    }
}
