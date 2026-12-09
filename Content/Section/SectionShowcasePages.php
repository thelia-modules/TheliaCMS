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

use OpenStudio\UxShowcaseBundle\Example\Example;
use OpenStudio\UxShowcaseBundle\Example\ExampleProviderInterface;
use OpenStudio\UxShowcaseBundle\Example\PreviewOptions;
use OpenStudio\UxShowcaseBundle\Library\ComponentStatus;

/**
 * The two pages of sections (every section, the icons) given to the library `flexy` of the component showcase, for a
 * Flexy theme that has no toolkit to list them in.
 *
 * Registered only where FlexyShowcase::givesPagesToShowcase() says so (see TheliaCMS::configureServices), in place of
 * SectionStories: a provider registered as a service feeds the library its pages name, and the registry refuses a slug
 * given twice.
 */
final readonly class SectionShowcasePages implements ExampleProviderInterface
{
    /**
     * @return iterable<Example>
     */
    public function getExamples(): iterable
    {
        $templates = \dirname(__DIR__, 2).'/templates/front/sections/toolkit/';

        // The first page reads the catalogue, the products and the contents of the site: the check command has none of it.
        foreach ([
            [SectionPages::ALL_SECTIONS, 'All sections', 'all.html.twig', true],
            [SectionPages::ICONS, 'CMS icons', 'icons.html.twig', false],
        ] as [$slug, $title, $file, $needsData]) {
            $source = file_get_contents($templates.$file);

            if (false === $source) {
                throw new \RuntimeException(\sprintf('The page "%s" cannot be read: "%s".', $title, $templates.$file));
            }

            yield new Example(
                component: null,
                slug: $slug,
                title: $title,
                source: $source,
                group: SectionPages::CATEGORY,
                preview: new PreviewOptions(needsData: $needsData ? true : null),
                status: ComponentStatus::Ready,
                library: FlexyShowcase::LIBRARY,
            );
        }
    }
}
