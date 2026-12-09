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

namespace TheliaCMS\Http\Admin;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Puts the neutral layout of the screens, `@CmsAdmin`, on two forwarders of the module that extend the templates of
 * the Thelia back office: the screens extend `@CmsAdmin/base.html.twig` on every host and draw as before here.
 */
final class CmsAdminTemplatesCompiler implements CompilerPassInterface
{
    public const string NAMESPACE = 'CmsAdmin';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem')) {
            return;
        }

        $container->getDefinition('twig.loader.native_filesystem')
            ->addMethodCall('addPath', [\dirname(__DIR__, 2).'/templates/cms-admin', self::NAMESPACE]);
    }
}
