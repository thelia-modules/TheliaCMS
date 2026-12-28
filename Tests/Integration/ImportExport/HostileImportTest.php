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

namespace TheliaCMS\Tests\Integration\ImportExport;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\HostileImportContract;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * An export file is not a trusted author: whoever can hand one to the import
 * command would otherwise put on the front what no back-office account may
 * publish. What it carries goes through the checks of the screens.
 */
final class HostileImportTest extends CmsIntegrationTestCase
{
    use HostileImportContract;
    use TransfersATheliaSite;

    public function testTheMarkupOfACatalogueItemIsFilteredToo(): void
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $product = $factory->product($factory->category(), $factory->taxRule(), $factory->currency(), ['ref' => 'HOSTILE-REF']);

        $report = $this->import(['catalogue_contents' => [[
            'type' => 'product',
            'key' => ['reference' => 'HOSTILE-REF', 'urls' => []],
            'contents' => [$this->locale() => $this->pageOfAFile('Fiche', self::HOSTILE)['contents'][$this->locale()]],
        ]]]);

        $content = $this->getService(ItemContentRepository::class)->find(CatalogueItemType::Product, (int) $product->getId(), $this->locale());

        foreach (['draft' => $content?->draftHtml, 'published' => $content?->publishedHtml] as $state => $html) {
            self::assertStringContainsString('<p>Bonjour</p>', (string) $html, \sprintf('The %s keeps what an item may hold.', $state));
            self::assertStringNotContainsString('<script', (string) $html, \sprintf('The %s loses its script.', $state));
            self::assertStringNotContainsString('onerror', (string) $html);
        }

        $this->assertWarned($report, 'HOSTILE-REF', 'filtered');
    }
}
