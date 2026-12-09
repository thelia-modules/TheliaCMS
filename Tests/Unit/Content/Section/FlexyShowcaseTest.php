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

namespace TheliaCMS\Tests\Unit\Content\Section;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use TheliaCMS\Content\Section\FlexyShowcase;
use TheliaCMS\Content\Section\SectionShowcasePages;
use TheliaCMS\Content\Section\SectionStories;

/**
 * Who lists the two pages of sections: the toolkit of the Flexy theme while it has one, the component showcase once it
 * has not and takes a page for a library it does not declare. Never both (the showcase refuses a slug given twice), and
 * neither where the showcase is absent or too old.
 */
final class FlexyShowcaseTest extends TestCase
{
    public function testAThemeWithoutItsToolkitAndAShowcaseThatTakesAPageGivesThePagesToTheShowcase(): void
    {
        self::assertTrue(FlexyShowcase::givesPagesToShowcase(self::THEME, self::NO_TOOLKIT, ExampleOfTheShowcase05::class));
    }

    public function testAThemeThatHasItsToolkitKeepsThePages(): void
    {
        self::assertFalse(FlexyShowcase::givesPagesToShowcase(self::THEME, self::THEME, ExampleOfTheShowcase05::class), 'The class of the toolkit exists: the toolkit lists the pages.');
    }

    public function testAShowcaseOlderThan05GetsNoPage(): void
    {
        self::assertFalse(FlexyShowcase::givesPagesToShowcase(self::THEME, self::NO_TOOLKIT, ExampleOfTheShowcase04::class), 'No `library` argument on Example: a page cannot name its library.');
    }

    public function testWithoutTheShowcaseThereIsNoPage(): void
    {
        self::assertFalse(FlexyShowcase::givesPagesToShowcase(self::THEME, self::NO_TOOLKIT, 'Nowhere\\Example'));
    }

    public function testWithoutTheThemeThereIsNoPage(): void
    {
        self::assertFalse(FlexyShowcase::givesPagesToShowcase('Nowhere\\Theme', self::NO_TOOLKIT, ExampleOfTheShowcase05::class), 'The library `flexy` is the theme\'s: no theme, nowhere to give a page.');
    }

    public function testTheProviderOfTheShowcaseIsRegisteredInPlaceOfTheStoriesOfTheToolkit(): void
    {
        $container = self::register(givesToShowcase: true, themeHasStories: true);

        self::assertTrue($container->hasDefinition(SectionShowcasePages::class));
        self::assertFalse($container->hasDefinition(SectionStories::class), 'Both would give the showcase the same slug twice.');
        self::assertTrue($container->getDefinition(SectionShowcasePages::class)->isAutoconfigured(), 'A provider that is a service reaches the library its pages name.');
    }

    public function testTheStoriesOfTheToolkitStayWhereThePagesDoNotGoToTheShowcase(): void
    {
        $container = self::register(givesToShowcase: false, themeHasStories: true);

        self::assertTrue($container->hasDefinition(SectionStories::class));
        self::assertFalse($container->hasDefinition(SectionShowcasePages::class), 'Not registered, so not loaded, where the showcase has no `Example::$library`.');
    }

    public function testNothingIsRegisteredOnAThemeWithoutStories(): void
    {
        $container = self::register(givesToShowcase: false, themeHasStories: false);

        self::assertFalse($container->hasDefinition(SectionStories::class));
        self::assertFalse($container->hasDefinition(SectionShowcasePages::class));
    }

    private const string THEME = self::class;

    private const string NO_TOOLKIT = 'Nowhere\\ToolkitController';

    private static function register(bool $givesToShowcase, bool $themeHasStories): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $instanceof = [];
        $configurator = new ContainerConfigurator($container, new PhpFileLoader($container, new FileLocator()), $instanceof, __FILE__, __FILE__);

        FlexyShowcase::registerPages($configurator->services(), $givesToShowcase, $themeHasStories);

        return $container;
    }
}

/** The constructor of `Example` in the showcase 0.5: a page names its library. */
final class ExampleOfTheShowcase05
{
    public function __construct(public ?string $component, public ?string $library = null)
    {
    }
}

/** The constructor of `Example` in the showcase 0.4: no library. */
final class ExampleOfTheShowcase04
{
    public function __construct(public ?string $component)
    {
    }
}
