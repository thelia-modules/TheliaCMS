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

namespace TheliaCMS\Tests\Integration\Content\Theme;

use OpenStudio\CmsBundle\Content\Theme\ComponentPropsReader;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * A component with no `@prop` documentation, read off the template of a theme folder of the tests: the components of
 * Flexy change with its releases (the CI installs its development branch), so no case of the module reads one of them
 * for what it declares.
 */
final class ThemeComponentUndocumentedTest extends CmsIntegrationTestCase
{
    public function testAnUndocumentedComponentStillReadsItsDeclaredProps(): void
    {
        $this->useTheFixtureTheme();

        $read = $this->getService(ComponentPropsReader::class)->read('Molecules:Undocumented:Base');
        $names = array_map(static fn ($prop) => $prop->name, $read['schema']->props);

        self::assertFalse($read['documented'], 'The control: the component documents nothing.');
        self::assertSame(['icon_left', 'fill', 'size'], $names, 'Declared in snake_case in the template, named the same in a document.');
    }

    private function useTheFixtureTheme(): void
    {
        $namespace = $this->getService(FrontTheme::class)->componentNamespace();
        $twig = $this->getService(Environment::class);
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../../Fixtures/theme-components', $namespace);
        $current = $twig->getLoader();

        // The theme comes first for its own names, the fixture folder answers for the one no theme ships.
        $twig->setLoader(new ChainLoader([$current, $loader]));
    }
}
