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

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use TheliaCMS\Compat\Legacy2x;
use TheliaCMS\Compat\LegacyClassesBoot;
use TheliaCMS\Compat\LegacyClassesCompiler;
use TheliaCMS\Tests\Fixtures\Legacy2x\NeedsTheOldRegistry;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventListener;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventSubscriber;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedSvgLevel;

/**
 * PHP does not load a class to check a parameter type: the alias of an old name a service only types has to be loaded by the
 * module, and listed for the boot of the next processes (the container is cached).
 */
final class LegacyClassesCompilerTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAConstructorTypedOnAnOldNameLoadsItsAliasAndListsIt(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('needs.old', new Definition(NeedsTheOldRegistry::class));
        $this->expectUserDeprecationMessage('Since thelia/cms-module 3.0: The class "TheliaCMS\Page\Kind\KindContents" is deprecated, use "OpenStudio\CmsBundle\Page\Kind\KindContents" instead. The alias is removed in 4.0.');

        (new LegacyClassesCompiler())->process($container);

        self::assertSame(['TheliaCMS\Page\Kind\KindContents'], $container->getParameter(Legacy2x::PARAMETER));
        self::assertTrue(class_exists('TheliaCMS\Page\Kind\KindContents', false));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAListenerTypedOnTheOldEventLoadsItsAlias(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('a.listener', (new Definition(OldEventListener::class))->addTag('kernel.event_listener', ['method' => '__invoke']));
        $this->expectUserDeprecationMessage('Since thelia/cms-module 3.0: The class "TheliaCMS\Form\SubmissionCheckEvent" is deprecated, use "OpenStudio\CmsBundle\Form\SubmissionCheckEvent" instead. The alias is removed in 4.0.');

        (new LegacyClassesCompiler())->process($container);

        self::assertSame(['TheliaCMS\Form\SubmissionCheckEvent'], $container->getParameter(Legacy2x::PARAMETER));
        self::assertTrue(class_exists('TheliaCMS\Form\SubmissionCheckEvent', false));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAServiceThatMentionsNoOldNameLoadsNothingAndTheListIsEmpty(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('a.level', new Definition(TaggedSvgLevel::class));
        // A subscriber that names the old event as a string and is typed on the new class has no type to load.
        $container->setDefinition('a.subscriber', (new Definition(OldEventSubscriber::class))->addTag('kernel.event_subscriber'));

        (new LegacyClassesCompiler())->process($container);

        self::assertSame([], $container->getParameter(Legacy2x::PARAMETER));

        foreach (array_keys(Legacy2x::CLASSES) as $old) {
            self::assertNotContains(strtolower($old), array_map('strtolower', array_merge(get_declared_classes(), get_declared_interfaces())), $old);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheBootLoadsTheListedNamesAndNothingWhenTheListIsEmpty(): void
    {
        (new LegacyClassesBoot([]))();

        self::assertFalse(class_exists('TheliaCMS\Page\PageImage', false));

        $this->expectUserDeprecationMessage('Since thelia/cms-module 3.0: The class "TheliaCMS\Page\PageImage" is deprecated, use "OpenStudio\CmsBundle\Page\PageImage" instead. The alias is removed in 4.0.');

        (new LegacyClassesBoot(['TheliaCMS\Page\PageImage']))();

        self::assertTrue(class_exists('TheliaCMS\Page\PageImage', false));
    }
}
