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

namespace TheliaCMS\Tests\Integration\Content\Site;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\InvalidSiteComponentException;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentSection;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * A component the site made and kept is a section like any other: in the
 * catalogue, checked in a document, drawn on the page and kept by the
 * publication. One still a draft is a prototype: in the catalogue, offered
 * to nobody.
 */
final class SiteComponentTest extends CmsIntegrationTestCase
{
    public function testAKeptComponentIsOfferedAndADraftIsInTheCatalogueAlone(): void
    {
        $repository = $this->getService(SiteComponentRepository::class);
        $repository->save((new SiteComponentValidator())->validate(PriceTable::component()), SiteComponentRepository::STATUS_READY);
        $draft = PriceTable::component();
        $repository->save(new SiteComponent('PriceGrid', $draft->label, $draft->description, $draft->props, $draft->sample, $draft->template), SiteComponentRepository::STATUS_DRAFT);

        $catalog = $this->getService(SectionCatalog::class);

        self::assertInstanceOf(SiteComponentSection::class, $catalog->find('Site:PriceTable'));
        self::assertArrayHasKey('Site:PriceTable', $catalog->offered(), 'Offered to the generator like any other component.');
        $prototype = $catalog->find('Site:PriceGrid');
        self::assertInstanceOf(SiteComponentSection::class, $prototype, 'A draft is a prototype: the pages holding it render it.');
        self::assertTrue($prototype->prototype);
        self::assertArrayNotHasKey('Site:PriceGrid', $catalog->offered(), 'A prototype is offered to nobody until it is kept for the whole site.');
    }

    public function testAPageHoldingTheComponentIsCheckedDrawnAndPublished(): void
    {
        $this->getService(SiteComponentRepository::class)->save((new SiteComponentValidator())->validate(PriceTable::component(css: '.plan { color: var(--color-primary); }')), SiteComponentRepository::STATUS_READY);
        $page = $this->createPage('Tarifs', published: false);

        try {
            $this->getService(DocumentValidator::class)->validate(new Document([new Section('plans', 'Site:PriceTable', ['plans' => [['price' => '9 €']]])]));
            self::fail('A document is checked against the props of the component.');
        } catch (InvalidDocumentException $exception) {
            self::assertStringContainsString('name', implode(' ', $exception->problems));
        }

        $this->writer()->saveContent((int) $page->getId(), $this->locale(), new Document([
            new Section('intro', 'cms:richtext', ['html' => '<h1>Tarifs</h1>']),
            new Section('plans', 'Site:PriceTable', ['title' => 'Nos formules', 'plans' => [['name' => 'Studio', 'price' => '40 €', 'details' => '<p>Une heure</p><script>alert(1)</script>']]]),
        ]));
        $this->writer()->publish((int) $page->getId(), $this->locale());

        $content = CmsPageContentQuery::create()->filterByPageId($page->getId())->filterByLocale($this->locale())->findOne();
        self::assertNotNull($content);
        $published = (string) $content->getPublishedHtml();

        self::assertStringContainsString('cms-site--price-table', (string) $content->getDraftHtml());
        self::assertStringContainsString('data-cms-section="plans"', $published);
        self::assertStringContainsString('<h3>Studio</h3>', $published);
        self::assertStringContainsString('cms-site cms-site--price-table', $published, 'The class the stylesheet is scoped to survives the publication.');
        self::assertStringNotContainsString('<script', $published, 'What a markup prop holds is filtered like any section.');
    }

    public function testTheCodeOfANewComponentIsFreeAndNeverChanges(): void
    {
        $repository = $this->getService(SiteComponentRepository::class);
        $component = (new SiteComponentValidator())->validate(PriceTable::component());
        $repository->save($component, SiteComponentRepository::STATUS_DRAFT);

        try {
            $repository->save($component, SiteComponentRepository::STATUS_DRAFT);
            self::fail('A new component takes a free code.');
        } catch (InvalidSiteComponentException $exception) {
            self::assertStringContainsString('already', $exception->getMessage());
        }

        $repository->save($component, SiteComponentRepository::STATUS_READY, replacing: 'PriceTable');
        self::assertSame(SiteComponentRepository::STATUS_READY, $repository->status('PriceTable'));
        self::assertSame($component->sample, $repository->find('PriceTable')?->sample, 'What is kept is read back as it was.');
    }
}
