<?php
declare(strict_types=1);

namespace UAServer\Component\UAFlipBook\Administrator\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Extension\MVCComponent;

class UAFlipBookComponent extends MVCComponent implements RouterServiceInterface
{
    use RouterServiceTrait;
}
