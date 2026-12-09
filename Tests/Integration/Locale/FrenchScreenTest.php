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

namespace TheliaCMS\Tests\Integration\Locale;

use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * A screen of the module read in French on Thelia: the labels come from the catalogue of the core, which the
 * translator of Thelia reads under `openstudio_cms`. The English screens print the key itself, so the byte tests
 * cannot tell a text that lost its translation.
 */
final class FrenchScreenTest extends AdminScreenTestCase
{
    public function testTheTagsScreenReadsInFrench(): void
    {
        $french = $this->catalogue('translations/openstudio_cms.fr_FR.php');
        self::assertNotSame('Add a tag', $french['Add a tag']);

        $text = $this->screen('/admin/cms/tags?lang=fr_FR')->filterXPath('//main')->text();

        self::assertStringContainsString($french['Add a tag'], $text);
        self::assertStringNotContainsString('Add a tag', $text);
    }

    public function testTheSideNavigationOfTheAdapterReadsInFrench(): void
    {
        $french = $this->catalogue('I18n/fr_FR.php');

        $navigation = $this->screen('/admin/cms/tags?lang=fr_FR')->filter('[data-testid="bo-nav-cms"]')->text();

        self::assertStringContainsString($french['Folders'], $navigation);
    }

    /**
     * @return array<string, string>
     */
    private function catalogue(string $file): array
    {
        $root = str_starts_with($file, 'translations/') ? BundleFiles::root() : \dirname(__DIR__, 3);
        $catalogue = require $root.'/'.$file;
        self::assertIsArray($catalogue);

        return $catalogue;
    }
}
