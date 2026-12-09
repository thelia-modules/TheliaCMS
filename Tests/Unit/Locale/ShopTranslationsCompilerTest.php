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

namespace TheliaCMS\Tests\Unit\Locale;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Contracts\Translation\TranslatorInterface;
use TheliaCMS\Locale\CoreTranslationsCompiler;
use TheliaCMS\Locale\ShopOverridingTranslator;
use TheliaCMS\Locale\ShopTranslationsCompiler;
use TheliaCMS\Tests\Unit\Locale\Stub\Core\AsksForTheInterface;
use TheliaCMS\Tests\Unit\Locale\Stub\Core\NamesItsTranslator;
use TheliaCMS\Tests\Unit\Locale\Stub\Outside;

/**
 * The pass hands the translator of the adapter to the services of the core, whether it runs before the autowiring (a parameter typed
 * on the interface, nothing given) or after (a reference already resolved), and to those only.
 */
final class ShopTranslationsCompilerTest extends TestCase
{
    private const string CORE = 'TheliaCMS\Tests\Unit\Locale\Stub\Core\\';

    public function testAParameterTheAutowiringHasNotFilledYetIsGivenTheAdapter(): void
    {
        $container = $this->container();
        $container->setDefinition('before', new Definition(AsksForTheInterface::class));

        $this->process($container);

        self::assertEquals(new Reference(ShopOverridingTranslator::class), $container->getDefinition('before')->getArgument('$translator'));
        self::assertSame(['before'], $container->getParameter(ShopTranslationsCompiler::REWIRED));
        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::LEFT));
    }

    /** The translator of Thelia, and the alias of the interface that points to it, both as an argument the autowiring resolved. */
    public function testAReferenceTheAutowiringResolvedIsReplaced(): void
    {
        $container = $this->container();
        $container->setDefinition('by-class', new Definition(AsksForTheInterface::class, [new Reference(CoreTranslationsCompiler::TRANSLATOR)]));
        $container->setDefinition('by-alias', new Definition(AsksForTheInterface::class, [new Reference(TranslatorInterface::class)]));

        $this->process($container);

        self::assertEquals(new Reference(ShopOverridingTranslator::class), $container->getDefinition('by-class')->getArgument(0));
        self::assertEquals(new Reference(ShopOverridingTranslator::class), $container->getDefinition('by-alias')->getArgument(0));
        self::assertCount(1, $container->getDefinition('by-alias')->getArguments(), 'The argument was replaced, no second one added.');
        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::LEFT));
    }

    public function testAReferenceInACallAndInAClosureIsReplacedToo(): void
    {
        $container = $this->container();
        $definition = new Definition(AsksForTheInterface::class, [new ServiceClosureArgument(new Reference(CoreTranslationsCompiler::TRANSLATOR))]);
        $definition->addMethodCall('translator', [new Reference(TranslatorInterface::class)]);
        $definition->setProperty('held', new Reference(CoreTranslationsCompiler::TRANSLATOR));
        $container->setDefinition('wide', $definition);

        $this->process($container);

        $wired = $container->getDefinition('wide');
        self::assertEquals(new ServiceClosureArgument(new Reference(ShopOverridingTranslator::class)), $wired->getArgument(0));
        self::assertEquals(new Reference(ShopOverridingTranslator::class), $wired->getMethodCalls()[0][1][0]);
        self::assertEquals(new Reference(ShopOverridingTranslator::class), $wired->getProperties()['held']);
        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::LEFT));
    }

    public function testAServiceThatNamesItsTranslatorKeepsIt(): void
    {
        $container = $this->container();
        $container->setDefinition('named', new Definition(NamesItsTranslator::class));
        $container->setDefinition('given', new Definition(AsksForTheInterface::class, [new Reference('translator')]));

        $this->process($container);

        self::assertSame([], $container->getDefinition('named')->getArguments());
        self::assertEquals(new Reference('translator'), $container->getDefinition('given')->getArgument(0));
        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::REWIRED));
    }

    public function testAServiceOutsideTheCoreKeepsTheTranslatorOfThelia(): void
    {
        $container = $this->container();
        $container->setDefinition('outside', new Definition(Outside\AsksForTheInterface::class, [new Reference(CoreTranslationsCompiler::TRANSLATOR)]));
        $container->setDefinition('outside-unfilled', new Definition(Outside\AsksForTheInterface::class));

        $this->process($container);

        self::assertEquals(new Reference(CoreTranslationsCompiler::TRANSLATOR), $container->getDefinition('outside')->getArgument(0));
        self::assertSame([], $container->getDefinition('outside-unfilled')->getArguments());
        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::REWIRED));
        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::LEFT));
    }

    /** A holder the pass does not know how to rewrite is not hidden: it is listed, so that a test (or a whitelist, with its reason) says so. */
    public function testAServiceOfTheCoreThatStillHoldsTheTranslatorOfTheliaIsListed(): void
    {
        $container = $this->container();
        $container->setDefinition('listed', new Definition(AsksForTheInterface::class, [new IteratorArgument([new Reference(CoreTranslationsCompiler::TRANSLATOR)])]));

        $this->process($container);

        self::assertSame(['listed'], $container->getParameter(ShopTranslationsCompiler::LEFT));
    }

    public function testWithoutTheTranslatorOfTheliaNothingIsDone(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('before', new Definition(AsksForTheInterface::class));

        (new ShopTranslationsCompiler(self::CORE))->process($container);

        self::assertSame([], $container->getDefinition('before')->getArguments());
        self::assertFalse($container->hasParameter(ShopTranslationsCompiler::REWIRED));
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(CoreTranslationsCompiler::TRANSLATOR, new Definition(\stdClass::class));
        $container->setDefinition('translator', new Definition(\stdClass::class));

        return $container;
    }

    private function process(ContainerBuilder $container): void
    {
        (new ShopTranslationsCompiler(self::CORE))->process($container);
    }
}
