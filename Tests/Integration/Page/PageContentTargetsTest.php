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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\ProvenanceMark;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\BuildsItemTargets;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Support\FakeAiGateway;

/**
 * The targets of pages built by the core, and the mark of an answer kept aside because its save was refused.
 */
final class PageContentTargetsTest extends CmsIntegrationTestCase
{
    use BuildsItemTargets;

    public function testAPageThatDoesNotExistHasNoTarget(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No CMS page #2000000000.');

        $this->getService(PageContentTargets::class)->forPage(2_000_000_000, $this->locale());
    }

    public function testAnAnswerKeptAsideKeepsItsMarkOnAPageAndOnAnItem(): void
    {
        $mark = ProvenanceMark::encode(FakeAiGateway::provenance()->toArray());
        $writer = $this->getService(ContentWriter::class);
        $document = Document::richText('<h2>Écarté</h2><p>Une réponse payée.</p>');
        $page = $this->createPage('Écartée', published: false);
        $writer->keepAside($this->getService(PageContentTargets::class)->forPage((int) $page->getId(), $this->locale()), $document, $mark);

        $factory = new FixtureFactory($this->getPropelConnection());
        $product = $factory->product($factory->category(), $factory->taxRule(), $factory->currency());
        $writer->keepAside($this->itemTarget(CatalogueItemType::Product, (int) $product->getId(), $this->locale()), $document, $mark);

        $connection = $this->getPropelConnection();
        self::assertSame($mark, $connection->query(\sprintf("SELECT provenance FROM cms_page_revision WHERE page_id = %d AND label = 'draft'", $page->getId()))->fetchColumn());
        self::assertSame($mark, $connection->query(\sprintf("SELECT provenance FROM cms_item_revision WHERE item_id = %d AND label = 'draft'", $product->getId()))->fetchColumn());
    }
}
