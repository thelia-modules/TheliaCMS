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

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Copies every service tagged with an old name (`thelia_cms.section`…) under the name the bundle collects now, attributes
 * included, and reports the deprecation.
 *
 * The pass of a module runs after the autoconfiguration (an old tag written by `#[AutoconfigureTag]` on a module's own interface
 * is already on its services) and before the iterators of the collectors are resolved.
 */
final readonly class LegacyServiceTagsCompiler implements CompilerPassInterface
{
    /**
     * @param array<string, string> $tags old tag => new tag
     */
    public function __construct(private array $tags = Legacy2x::TAGS)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        foreach ($this->tags as $old => $new) {
            foreach ($container->findTaggedServiceIds($old) as $id => $attributesOfEachTag) {
                trigger_deprecation('thelia/cms-module', '3.0', 'The service "%s" is tagged "%s", renamed "%s": tag it with the new name, the old one is removed in 4.0.', $id, $old, $new);

                $definition = $container->getDefinition($id);

                foreach ($attributesOfEachTag as $attributes) {
                    if (!\in_array($attributes, $definition->getTag($new), true)) {
                        $definition->addTag($new, $attributes);
                    }
                }
            }
        }
    }
}
