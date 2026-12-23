<?php
defined('_JEXEC') or die;
use Joomla\CMS\Installer\InstallerAdapter;
class com_uaflipbookInstallerScript { public function install(InstallerAdapter $a):bool{return $this->schema();} public function update(InstallerAdapter $a):bool{return $this->schema();} private function schema():bool{$db=\Joomla\CMS\Factory::getDbo();$db->setQuery('CREATE TABLE IF NOT EXISTS '.$db->quoteName($db->getPrefix().'uaflipbook_catalogs').' (id int unsigned NOT NULL AUTO_INCREMENT,title varchar(190) NOT NULL,description text NULL,folders mediumtext NOT NULL,files mediumtext NOT NULL,created datetime NOT NULL,modified datetime NOT NULL,PRIMARY KEY(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')->execute();return true;} }
