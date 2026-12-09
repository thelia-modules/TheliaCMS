<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TheliaCMS\Tests\Integration\Compat;

use App\Kernel;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The kernel of the host, compiled in a folder of its own under `var/cache/` (named by the test, written new at each run and
 * removed by it): a compiled container of the host would hide what the compilation does, and the cache of the suites
 * (`var/cache/test`) is never touched. Same modules, same database as every other integration test.
 */
class CompatKernel extends Kernel
{
    /** The folder under `var/cache/` the test chose. */
    public static string $cacheFolder = 'compat-2x-unset';

    public function getProjectDir(): string
    {
        // The folder of composer.json the kernel finds from this file is the module's: the project is the host.
        return \dirname((new \ReflectionClass(Kernel::class))->getFileName(), 2);
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.self::$cacheFolder;
    }

    /** The relative imports of the host kernel (`../config/…`) are read from its own folder, not from the folder of this class. */
    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container->withPath($this->hostKernelFile()));
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        parent::configureRoutes($routes->withPath($this->hostKernelFile()));
    }

    private function hostKernelFile(): string
    {
        return (string) (new \ReflectionClass(Kernel::class))->getFileName();
    }
}
