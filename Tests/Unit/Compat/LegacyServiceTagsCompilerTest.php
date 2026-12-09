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

namespace TheliaCMS\Tests\Unit\Compat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use TheliaCMS\Compat\LegacyServiceTagsCompiler;

final class LegacyServiceTagsCompilerTest extends TestCase
{
    /**
     * The eight tags 9R renamed, written out here (not read from the table of the module, which this pins).
     *
     * @return iterable<string, array{string, string}>
     */
    public static function renamedTags(): iterable
    {
        yield 'content kind' => ['thelia_cms.content_kind', 'openstudio_cms.content_kind'];
        yield 'section' => ['thelia_cms.section', 'openstudio_cms.section'];
        yield 'section provider' => ['thelia_cms.section_provider', 'openstudio_cms.section_provider'];
        yield 'partial' => ['thelia_cms.partial', 'openstudio_cms.partial'];
        yield 'place writer' => ['thelia_cms.place_writer', 'openstudio_cms.place_writer'];
        yield 'generator tool' => ['thelia_cms.generator_tool', 'openstudio_cms.generator_tool'];
        yield 'cache purger' => ['thelia_cms.cache_purger', 'openstudio_cms.cache_purger'];
        yield 'svg optimization level' => ['theliacms.svg_optimization_level', 'openstudio_cms.svg_optimization_level'];
    }

    #[DataProvider('renamedTags')]
    public function testAServiceTaggedByTheOldNameIsTaggedByTheNewOneWithItsAttributesAndTheDeprecationIsReported(string $old, string $new): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('a.service', (new Definition(\stdClass::class))->addTag($old, ['priority' => 7]));

        $this->expectUserDeprecationMessage(\sprintf('Since thelia/cms-module 3.0: The service "a.service" is tagged "%s", renamed "%s": tag it with the new name, the old one is removed in 4.0.', $old, $new));

        (new LegacyServiceTagsCompiler())->process($container);

        self::assertSame([['priority' => 7]], $container->getDefinition('a.service')->getTag($new));
        self::assertArrayHasKey('a.service', $container->findTaggedServiceIds($new));
    }

    public function testAServiceAlreadyTaggedByBothNamesKeepsOneTagOfTheNewName(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('a.service', (new Definition(\stdClass::class))->addTag('thelia_cms.section')->addTag('openstudio_cms.section'));

        $this->expectUserDeprecationMessage('Since thelia/cms-module 3.0: The service "a.service" is tagged "thelia_cms.section", renamed "openstudio_cms.section": tag it with the new name, the old one is removed in 4.0.');

        (new LegacyServiceTagsCompiler())->process($container);

        self::assertCount(1, $container->getDefinition('a.service')->getTag('openstudio_cms.section'));
    }

    public function testAHostThatTagsNothingByAnOldNameSeesNoDeprecationAndNoTag(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('a.service', (new Definition(\stdClass::class))->addTag('openstudio_cms.section'));

        (new LegacyServiceTagsCompiler())->process($container);

        self::assertCount(1, $container->getDefinition('a.service')->getTag('openstudio_cms.section'));
        self::assertSame([], $container->getDefinition('a.service')->getTag('thelia_cms.section'));
    }
}
