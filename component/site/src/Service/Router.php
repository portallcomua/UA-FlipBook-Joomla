<?php
declare(strict_types=1);

namespace UAServer\Component\UAFlipBook\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\Router\RouterView;
use Joomla\CMS\Component\Router\RouterViewConfiguration;
use Joomla\CMS\Component\Router\Rules\MenuRules;
use Joomla\CMS\Component\Router\Rules\NomenuRules;
use Joomla\CMS\Component\Router\Rules\StandardRules;
use Joomla\CMS\Menu\AbstractMenu;

class Router extends RouterView
{
    public function __construct(SiteApplication $app, AbstractMenu $menu)
    {
        $catalogs = new RouterViewConfiguration('catalogs');
        $this->registerView($catalogs);

        $catalog = (new RouterViewConfiguration('catalog'))
            ->setKey('id')
            ->setParent($catalogs);
        $this->registerView($catalog);

        parent::__construct($app, $menu);

        $this->attachRule(new MenuRules($this));
        $this->attachRule(new StandardRules($this));
        $this->attachRule(new NomenuRules($this));
    }

    public function getCatalogSegment(string $id, array $query): array
    {
        $cleanId = (int) $id;
        return $cleanId > 0 ? [$cleanId => (string) $cleanId] : [];
    }

    public function getCatalogId(string $segment, array $query): int|false
    {
        return ctype_digit($segment) && (int) $segment > 0 ? (int) $segment : false;
    }
}
