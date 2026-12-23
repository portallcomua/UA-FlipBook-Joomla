<?php
namespace UAServer\Component\UAFlipBook\Administrator\View\Dashboard;defined('_JEXEC') or die;
use Joomla\CMS\Factory;use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
class HtmlView extends BaseHtmlView {
 public array $items=[];public array $license=[];public string $checkoutUrl='';public string $price='';public ?object $editItem=null;public array $availableFiles=[];
 public function display($tpl=null):void{
  $a=Factory::getApplication();if(!$a->getIdentity()->authorise('core.manage','com_uaflipbook'))throw new \RuntimeException('Not authorised',403);
  $db=Factory::getDbo();$db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->order('title ASC'));$this->items=(array)$db->loadObjectList();
  $editId=$a->getInput()->getInt('edit_id');if($editId){$db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->where('id='.(int)$editId));$this->editItem=$db->loadObject();}
  $base=JPATH_ROOT.'/images/pdf';$root=realpath(JPATH_ROOT);if(is_dir($base)){try{$it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base,\FilesystemIterator::SKIP_DOTS));foreach($it as $f){if(!$f->isFile()||strtolower($f->getExtension())!=='pdf')continue;$real=$f->getRealPath();if(!$real||!$root||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))continue;$this->availableFiles[]=str_replace(JPATH_ROOT.DIRECTORY_SEPARATOR,'',$real);if(count($this->availableFiles)>=500)break;}}catch(\Throwable $e){}}
  sort($this->availableFiles,SORT_NATURAL|SORT_FLAG_CASE);
  $this->license=\UAServer\Component\UAFlipBook\Administrator\Model\License::status();$this->checkoutUrl=\UAServer\Component\UAFlipBook\Administrator\Model\License::checkoutUrl();$this->price=\UAServer\Component\UAFlipBook\Administrator\Model\License::price();parent::display($tpl);
 }
}
