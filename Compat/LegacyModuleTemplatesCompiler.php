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

namespace TheliaCMS\Compat;

use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Serves the templates that moved to the bundle under their old name too: `@TheliaCMSModule/front/<partial>.html.twig`, which a
 * theme of 2.x extends or includes, is read from `templates/` of the bundle when `templates/` of the module has no such file.
 *
 * Twig reads the paths of a namespace in the order they were added: the path of the bundle goes right after the last one the
 * module registered, so a template the module keeps (three of `front/`) is always its own. The whole `templates/` folder of the
 * bundle is added (Twig has no path that stops at a subfolder): `@TheliaCMSModule/backOffice/…`, `admin/…` and
 * `default-theme/…` resolve too, for the names the module has no file of.
 */
final readonly class LegacyModuleTemplatesCompiler implements CompilerPassInterface
{
    public function __construct(private ?string $templates = null)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem')) {
            return;
        }

        $loader = $container->getDefinition('twig.loader.native_filesystem');
        $calls = $loader->getMethodCalls();
        $after = \count($calls);

        foreach ($calls as $position => $call) {
            if ('addPath' === $call[0] && Legacy2x::TEMPLATE_NAMESPACE === ($call[1][1] ?? null)) {
                $after = $position + 1;
            }
        }

        $path = $this->templates ?? \dirname((new \ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2).'/templates';
        array_splice($calls, $after, 0, [['addPath', [$path, Legacy2x::TEMPLATE_NAMESPACE]]]);
        $loader->setMethodCalls($calls);
    }
}
