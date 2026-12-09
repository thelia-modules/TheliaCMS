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

namespace TheliaCMS\Theme;

use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Names the `templates/` folder of the bundle (found by the file of its class, wherever Composer installed it)
 * `@OpenStudioCms`, the namespace the templates of the core are named by on every host. Thelia keeps
 * `@TheliaCMSModule` for the `templates/` folder of the module alone: the two names never read the same folder.
 */
final class OpenStudioCmsTemplatesCompiler implements CompilerPassInterface
{
    public const string NAMESPACE = 'OpenStudioCms';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem')) {
            return;
        }

        $container->getDefinition('twig.loader.native_filesystem')
            ->addMethodCall('addPath', [\dirname((new \ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2).'/templates', self::NAMESPACE]);
    }
}
