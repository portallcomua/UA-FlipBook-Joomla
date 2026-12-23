<?php
declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container) {
                $plugin = new \UAServer\Plugin\Content\Uaflipbook\Extension\Uaflipbook(
                    $container->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('content', 'uaflipbook')
                );
                return $plugin;
            }
        );
    }
};
