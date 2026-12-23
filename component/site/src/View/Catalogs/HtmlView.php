<?php
namespace UAServer\Component\UAFlipBook\Site\View\Catalogs;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/Project.php';

class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public string $bannerHtml = '';
    public string $allProjectsUrl = 'https://uaserver.pp.ua/';

    public function display($tpl = null): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select('id,title,description,created')->from('#__uaflipbook_catalogs')->order('title ASC'));
        $this->items = (array) $db->loadObjectList();
        $this->bannerHtml = \UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();
        $this->allProjectsUrl = \UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
        parent::display($tpl);
    }
}
