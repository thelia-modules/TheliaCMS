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

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The kernel of the host with a module written for 2.x registered in it (`Tests/Fixtures/Legacy2x/services.php`): the services
 * it declares go through the real compilation of Thelia, the passes of the module included.
 */
final class Legacy2xKernel extends CompatKernel
{
    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->import(\dirname(__DIR__, 2).'/Fixtures/Legacy2x/services.php');
    }
}
