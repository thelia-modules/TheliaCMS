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

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Content\Site\ThemeComponentVariants;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use Twig\Error\RuntimeError;

/**
 * Every component the installed theme opens to pages either gives a variant
 * that draws the same markup, or says which prop prevents it.
 */
final class ThemeComponentVariantsTest extends CmsIntegrationTestCase
{
    public function testEachComponentOfTheThemeGivesAVariantThatDrawsItAlikeOrSaysWhyNot(): void
    {
        $catalog = $this->getService(SectionCatalog::class);
        $sources = array_filter($catalog->all(), static fn (object $section): bool => $section instanceof ThemeComponentSection);

        if (!isset($sources['Layouts:Subheader:Base'])) {
            self::markTestSkipped('The theme of this host does not open the components of Flexy to pages.');
        }

        $variants = $this->getService(ThemeComponentVariants::class);
        $refused = [];
        $codes = [];

        foreach (array_values($sources) as $rank => $source) {
            if (null !== $variants->refusal($source)) {
                $refused[] = $source->name();

                continue;
            }

            $codes[$source->name()] = 'Variant'.$rank;
            $variant = $this->getService(SiteComponentValidator::class)->validate($variants->of($source, 'Variant'.$rank, 'Variant'));
            $this->getService(SiteComponentRepository::class)->save($variant, SiteComponentRepository::STATUS_DRAFT);
        }

        self::assertSame(['Layouts:Subheader:Base'], $refused);
        self::assertCount(\count($sources) - 1, $codes);
        $catalog->reset();
        $filled = $empty = [];

        foreach ($codes as $name => $code) {
            $source = $catalog->find($name);
            $section = $catalog->find('Site:'.$code);
            self::assertNotNull($source);
            self::assertNotNull($section);

            try {
                $drawn = $source->render($source->normalizeProps($source->sample()), 'en_US');
            } catch (RuntimeError) {
                // The card of Flexy fails on a product that is not there; the variant leaves its place empty.
                $drawn = '';
            }

            // A card of a product the shop of the tests does not have shows nothing, variant or not.
            '' === trim($drawn) ? $empty[] = $name : $filled[] = $name;
            self::assertSame(
                '' === trim($drawn) ? '' : \sprintf('<div class="cms-site cms-site--%s cms-site-bare">%s</div>', strtolower($code), $drawn),
                $section->render($section->normalizeProps($section->sample()), 'en_US'),
                $name,
            );
        }

        self::assertContains('Molecules:Rating:Base', $filled);
        self::assertGreaterThan(\count($empty), \count($filled), 'Drawn with nothing: '.implode(', ', $empty));
    }
}
