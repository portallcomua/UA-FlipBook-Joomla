<?php
namespace UAServer\Component\UAFlipBook\Site\View\Catalog;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;
require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/License.php';
require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/Project.php';
require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/RemotePdf.php';
class HtmlView extends BaseHtmlView
{
 public object $catalog; public array $pdfs=[]; public string $bannerHtml=''; public string $allProjectsUrl='https://uaserver.pp.ua/';
 public function display($tpl=null):void
 {
  $id=Factory::getApplication()->getInput()->getInt('id');$db=Factory::getContainer()->get(DatabaseInterface::class);
  $db->setQuery($db->getQuery(true)->select('*')->from('#__uaflipbook_catalogs')->where('id='.(int)$id));$this->catalog=$db->loadObject();
  if(!$this->catalog || (isset($this->catalog->published) && (int) $this->catalog->published !== 1))throw new \RuntimeException(Text::_('COM_UAFLIPBOOK_ERROR_CATALOG_NOT_FOUND'),404);
  $document=Factory::getApplication()->getDocument();$document->setTitle((string)$this->catalog->title);
  if(trim((string)$this->catalog->description)!=='')$document->setDescription(strip_tags((string)$this->catalog->description));
  $folders=json_decode((string)$this->catalog->folders,true)?:[];$files=json_decode((string)$this->catalog->files,true)?:[];$found=[];
  $titles=json_decode((string)($this->catalog->pdf_titles??''),true)?:[];
  $coverFile=trim((string)($this->catalog->cover_file??''));$coverPage=max(1,(int)($this->catalog->preview_page??1));$root=realpath(JPATH_ROOT);
  $add=static function(string $path)use(&$found,$root,$titles,$coverFile,$coverPage):void{
   $raw=trim($path);
   if(\UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf::isRemoteUrl($raw)){
    $t=trim((string)($titles[$raw]??''));
    $found[$raw]=['path'=>$raw,'remote'=>true,'url'=>$raw,'directUrl'=>$raw,'title'=>$t!==''?$t:\UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf::titleFromUrl($raw),'size'=>0,'coverPage'=>$raw===$coverFile?$coverPage:1];
    return;
   }
   $path=ltrim(str_replace('\\','/',$path),'/');if(!$path||str_contains($path,'..')||strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='pdf')return;
   $real=realpath(JPATH_ROOT.'/'.$path);if(!$real||!$root||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)||!is_file($real)||!is_readable($real))return;
   $found[$path]=['path'=>$path,'url'=>rtrim(Uri::root(false),'/').'/'.implode('/',array_map('rawurlencode',explode('/',$path))),'title'=>trim((string)($titles[$path]??''))!==''?trim((string)$titles[$path]):pathinfo($path,PATHINFO_FILENAME),'size'=>(int)filesize($real),'coverPage'=>$path===$coverFile?$coverPage:1];
  };
  // The selected cover PDF must be opened first after a visitor clicks a catalogue.
  if($coverFile!=='')$add($coverFile);
  foreach($files as $file)$add((string)$file);
  foreach($folders as $folder){$folder=trim(str_replace('\\','/',(string)$folder),'/');$base=realpath(JPATH_ROOT.'/'.$folder);if(!$base||!$root||!str_starts_with($base,$root.DIRECTORY_SEPARATOR)||!is_dir($base))continue;
   try{$it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base,\FilesystemIterator::SKIP_DOTS));foreach($it as $entry)if($entry->isFile()&&strtolower($entry->getExtension())==='pdf')$add(str_replace(JPATH_ROOT.DIRECTORY_SEPARATOR,'',$entry->getPathname()));}catch(\Throwable $e){}
  }
  if($coverFile!==''&&isset($found[$coverFile])){
   $primary=$found[$coverFile];unset($found[$coverFile]);uksort($found,'strnatcasecmp');$found=[$coverFile=>$primary]+$found;
  }else{uksort($found,'strnatcasecmp');}
  $this->pdfs=array_values($found);
  foreach($this->pdfs as $pIdx=>&$pItem){if(!empty($pItem['remote'])){$pItem['url']=\UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf::catalogProxyUrl((int)$this->catalog->id,(int)$pIdx);}}
  unset($pItem);
  $license=\UAServer\Component\UAFlipBook\Administrator\Model\License::status();if(empty($license['valid']))$this->pdfs=array_slice($this->pdfs,0,10);
  $this->bannerHtml=\UAServer\Component\UAFlipBook\Administrator\Model\Project::bannerHtml();$this->allProjectsUrl=\UAServer\Component\UAFlipBook\Administrator\Model\Project::allProjectsUrl();
  parent::display($tpl);
 }
}
