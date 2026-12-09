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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Generation\Admin\TranslationSources;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The languages a page holds a draft in, and what a translation is written from, read from the page by its id.
 */
final class TranslationSourcesTest extends CmsIntegrationTestCase
{
    public function testTheLanguagesOfAPageThatHoldADraftAreOfferedExceptTheOneOnScreen(): void
    {
        $page = $this->createPage('Notre atelier', published: false);
        $other = $this->otherLocale();
        $this->writer()->saveContent((int) $page->getId(), $other, Document::richText('<h2>Our workshop</h2>'));

        $fromHere = $this->sources()->forPage((int) $page->getId(), $this->locale());
        $fromThere = $this->sources()->forPage((int) $page->getId(), $other);

        self::assertSame([$other], array_column($fromHere, 'locale'));
        self::assertSame([$this->locale()], array_column($fromThere, 'locale'));
        self::assertNotSame('', $fromHere[0]['label']);
    }

    public function testALanguageWithAnEmptyDraftOrNoRowIsNotOffered(): void
    {
        $page = $this->createPage('Notre atelier', published: false);
        $other = $this->otherLocale();
        $this->writer()->saveContent((int) $page->getId(), $other, new Document([]));

        self::assertSame([], $this->sources()->forPage((int) $page->getId(), $this->locale()), 'An empty document says nothing.');
        self::assertSame([], $this->sources()->forPage(2_000_000_000, $this->locale()), 'A page that is not there.');
    }

    public function testTheSourceOfAPageIsItsDraftWithTheFingerprintOfItsHeader(): void
    {
        $page = $this->createPage('Notre atelier', html: '<h2>Notre atelier</h2>', published: false);
        (new PropelPageRows())->writeTexts((int) $page->getId(), new StoredPageTexts($this->locale(), 'Notre atelier', null, null, '<p>Un atelier.</p>'), null);

        $source = $this->sources()->pageSource((int) $page->getId(), $this->locale());

        self::assertNotNull($source);
        self::assertStringContainsString('Notre atelier', $source->document->toJson());
        $freshness = $this->getService(TranslationFreshness::class);
        $expected = $freshness->source($source->document, ['title' => 'Notre atelier', 'chapo' => '<p>Un atelier.</p>', 'description' => null, 'og_title' => null, 'og_description' => null]);
        self::assertEquals($expected, $source, 'The fingerprint covers the five columns of the header as the page holds them.');

        (new PropelPageRows())->writeTexts((int) $page->getId(), new StoredPageTexts($this->locale(), 'Notre atelier', null, null, '<p>Un autre atelier.</p>'), null);
        self::assertNotEquals($source->header, $this->sources()->pageSource((int) $page->getId(), $this->locale())?->header, 'A word of the header moves the fingerprint.');
        self::assertNull($this->sources()->pageSource((int) $page->getId(), 'yy_YY'), 'No draft in that language, no source.');
    }

    public function testTheHeaderOfALanguageIsItsOwnWithNoFallback(): void
    {
        $page = $this->createPage('Notre atelier', published: false);
        $other = $this->otherLocale();
        (new PropelPageRows())->writeTexts((int) $page->getId(), new StoredPageTexts($this->locale(), 'Notre atelier', null, null, '<p>Un atelier.</p>', '<p>Fondé en 1987.</p>', null, null, 'Atelier', 'Un atelier à Lyon'), null);

        $header = $this->sources()->pageHeader((int) $page->getId(), $this->locale());

        self::assertEquals(new PageHeader('Notre atelier', '<p>Un atelier.</p>', '<p>Fondé en 1987.</p>', 'Atelier', 'Un atelier à Lyon'), $header);
        self::assertNull($this->sources()->pageHeader((int) $page->getId(), $other), 'A language the header says nothing in has none, whatever the others say.');
    }

    private function otherLocale(): string
    {
        $other = LangQuery::create()->filterByActive(true)->filterById(Lang::getDefaultLanguage()->getId(), Criteria::NOT_EQUAL)->orderById()->findOne();
        self::assertNotNull($other, 'The shop of the tests has a second active language.');

        return (string) $other->getLocale();
    }

    private function sources(): TranslationSources
    {
        return $this->getService(TranslationSources::class);
    }
}
