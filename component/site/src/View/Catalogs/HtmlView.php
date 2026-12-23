<?php
namespace UAServer\Component\UAFlipBook\Site\View\Catalogs;defined('_JEXEC') or die;
use Joomla\CMS\Factory;use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
class HtmlView extends BaseHtmlView{public array $items=[];public function display($tpl=null):void{$db=Factory::getDbo();$db->setQuery($db->getQuery(true)->select('id,title,description,created')->from('#__uaflipbook_catalogs')->order('title ASC'));$this->items=(array)$db->loadObjectList();parent::display($tpl);}}
