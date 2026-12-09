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

namespace TheliaCMS\Content\Section;

use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;

/**
 * Whether the module gives its two pages of sections to the component showcase itself, instead of to the toolkit of the
 * Flexy theme: the theme is there, its toolkit is not (`FlexyBundle\Controller\ToolkitController` no longer exists), and
 * the showcase installed lets a provider give a documentation page to a library it does not declare (`Example::$library`,
 * from 0.5).
 *
 * One rule for both places that ask: the container build (which provider to register) and the links of the screens. The
 * classes are named as strings, so asking never loads one that is not there; each can be replaced to try a host that
 * does not exist yet.
 */
final class FlexyShowcase
{
    /** The library of the showcase the pages belong to: the one the Flexy theme declares. */
    public const string LIBRARY = 'flexy';

    public const string THEME = 'FlexyBundle\FlexyBundle';

    public const string TOOLKIT = 'FlexyBundle\Controller\ToolkitController';

    public const string EXAMPLE = 'OpenStudio\UxShowcaseBundle\Example\Example';

    public static function givesPagesToShowcase(string $theme = self::THEME, string $toolkit = self::TOOLKIT, string $example = self::EXAMPLE): bool
    {
        if (!class_exists($theme) || class_exists($toolkit) || !class_exists($example)) {
            return false;
        }

        $constructor = (new \ReflectionClass($example))->getConstructor();

        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            if ('library' === $parameter->getName()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Registers the provider of the two pages of sections: SectionShowcasePages where they go to the showcase (the
     * registry of the showcase refuses a slug given twice, so SectionStories is then left out), SectionStories where the
     * toolkit of the theme lists them (also for a showcase of 0.4, which reads them from the theme), nothing on another
     * theme.
     */
    public static function registerPages(ServicesConfigurator $services, ?bool $givesToShowcase = null, ?bool $themeHasStories = null): void
    {
        if ($givesToShowcase ?? self::givesPagesToShowcase()) {
            $services->set(SectionShowcasePages::class)
                ->autowire(true)
                ->autoconfigure(true);

            return;
        }

        if ($themeHasStories ?? interface_exists('FlexyBundle\Toolkit\StoryProviderInterface')) {
            $services->set(SectionStories::class)
                ->autowire(true)
                ->autoconfigure(true);
        }
    }
}
