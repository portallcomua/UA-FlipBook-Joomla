CREATE TABLE IF NOT EXISTS `#__uaflipbook_catalogs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `description` text NULL,
  `folders` mediumtext NOT NULL,
  `files` mediumtext NOT NULL,
  `preview_page` int unsigned NOT NULL DEFAULT 1,
  `pdf_titles` mediumtext NULL,
  `columns_count` tinyint unsigned NOT NULL DEFAULT 3,
  `display_mode` varchar(20) NOT NULL DEFAULT 'grid',
  `cover_file` varchar(500) NULL,
  `published` tinyint(1) NOT NULL DEFAULT 1,
  `indexed_text` longtext NULL,
  `created` datetime NOT NULL,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
