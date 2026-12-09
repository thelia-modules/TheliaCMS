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

use OpenStudio\CmsBundle\Tests\Support\Partial\FakePartial;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TheliaCMS\Tests\Fixtures\Legacy2x\LegacyContentKind;
use TheliaCMS\Tests\Fixtures\Legacy2x\NeedsTheOldRegistry;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventListener;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventSubscriber;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedCachePurger;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedGeneratorTool;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedPlaceWriter;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedSection;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedSectionProvider;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedSvgLevel;

/*
 * What a module written for 2.x registers, as the kernel of the tests (Legacy2xKernel) imports it: the classes name the old
 * interfaces, event and registry; the services that are not autoconfigured carry the old tag and nothing else, so a collector
 * that reads the new name finds them only through LegacyServiceTagsCompiler.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Autoconfigured by the old interface (an alias of the new one): tagged with the new name by itself.
    $services->set(LegacyContentKind::class)->autowire()->autoconfigure()->public();
    $services->set(NeedsTheOldRegistry::class)->autowire()->public();

    // Registered by event listener attribute and by subscriber, both on the old name of the event.
    $services->set(OldEventListener::class)->autowire()->autoconfigure();
    $services->set(OldEventSubscriber::class)->autowire()->autoconfigure();

    // One service per old tag, each with the old tag only.
    $services->set('legacy2x.kind', LegacyContentKind::class)->args(['legacy2x_tagged'])->public()->tag('thelia_cms.content_kind');
    $services->set('legacy2x.section', TaggedSection::class)->public()->tag('thelia_cms.section');
    $services->set('legacy2x.section_provider', TaggedSectionProvider::class)->public()->tag('thelia_cms.section_provider');
    $services->set('legacy2x.partial', FakePartial::class)->args(['legacy-partial'])->public()->tag('thelia_cms.partial');
    $services->set('legacy2x.place_writer', TaggedPlaceWriter::class)->public()->tag('thelia_cms.place_writer');
    $services->set('legacy2x.generator_tool', TaggedGeneratorTool::class)->public()->tag('thelia_cms.generator_tool');
    $services->set('legacy2x.cache_purger', TaggedCachePurger::class)->public()->tag('thelia_cms.cache_purger');
    $services->set('legacy2x.svg_level', TaggedSvgLevel::class)->public()->tag('theliacms.svg_optimization_level');
};
