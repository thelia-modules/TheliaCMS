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

use OpenStudio\UxShowcaseBundle\Example\Example;
use OpenStudio\UxShowcaseBundle\Library\ComponentStatus;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Content\Section\SectionShowcasePages;

/**
 * The two pages the module gives the component showcase: the same slugs as in the toolkit, in the library of the theme.
 */
final class SectionShowcasePagesTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Example::class) || !(new \ReflectionClass(Example::class))->hasProperty('library')) {
            self::markTestSkipped('The component showcase takes no page for another library before 0.5.');
        }
    }

    public function testTheTwoPagesKeepTheSlugsTheToolkitGaveThem(): void
    {
        $pages = iterator_to_array((new SectionShowcasePages())->getExamples(), false);

        self::assertSame(['cms-all-sections', 'cms-cms-icons'], array_map(static fn (Example $page): string => $page->slug, $pages));
    }

    public function testEachPageIsADocumentationPageOfTheLibraryOfTheThemeReadyToRead(): void
    {
        foreach ((new SectionShowcasePages())->getExamples() as $page) {
            self::assertNull($page->component, 'A documentation page, not an example of a component.');
            self::assertSame('flexy', $page->library);
            self::assertSame('CMS', $page->group);
            self::assertSame(ComponentStatus::Ready, $page->status);
            self::assertStringContainsString('<div class="Story">', (string) $page->source, 'The source is the template of the page, read from the module.');
        }
    }

    public function testOnlyThePageOfEverySectionIsMarkedAsNeedingData(): void
    {
        $needsData = [];

        foreach ((new SectionShowcasePages())->getExamples() as $page) {
            $needsData[$page->slug] = $page->preview->needsData;
        }

        self::assertSame(['cms-all-sections' => true, 'cms-cms-icons' => null], $needsData, 'It reads the catalogue, the products and the contents; the check command has none.');
    }
}
