<?php
declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Component\Router\RouterFactoryInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Extension\Service\Provider\RouterFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use UAServer\Component\UAFlipBook\Administrator\Extension\UAFlipBookComponent;

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'UAServer\\Component\\UAFlipBook\\Administrator\\' => dirname(__DIR__) . '/src/',
        'UAServer\\Component\\UAFlipBook\\Site\\' => JPATH_SITE . '/components/com_uaflipbook/src/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
        return;
    }
});

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new MVCFactory('\\UAServer\\Component\\UAFlipBook'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\UAServer\\Component\\UAFlipBook'));
        $container->registerServiceProvider(new RouterFactory('\\UAServer\\Component\\UAFlipBook'));

        $container->set(
            ComponentInterface::class,
            static function (Container $container): ComponentInterface {
                $component = new UAFlipBookComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));
                $component->setRouterFactory($container->get(RouterFactoryInterface::class));
                return $component;
            }
        );
    }
};
