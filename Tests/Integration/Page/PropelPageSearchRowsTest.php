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

use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageSearchRowsContract;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\CmsPageSearchQuery;
use TheliaCMS\Page\PropelPageSearchRows;

/**
 * The search of the site on Thelia: `MATCH ... AGAINST` over `cms_page_search`. Outside the transaction of the suite,
 * because InnoDB shows a FULLTEXT row only once it has committed; the pages written (the texts, the contents and the
 * index rows go with them by their keys) are removed at the end.
 */
final class PropelPageSearchRowsTest extends IntegrationTestCase
{
    use PageSearchRowsContract;

    protected bool $useTransaction = false;

    /** @var list<int> */
    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        if ([] !== $this->pages) {
            CmsPageQuery::create()->filterById($this->pages)->delete();
        }

        $this->pages = [];
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    /**
     * The model spells a four-byte character out and the connection cannot carry one: an expression that is not
     * written the same way is refused by the engine.
     */
    public function testAnExpressionWithAFourByteCharacterIsWrittenAsTheTextIsStored(): void
    {
        $page = $this->storePage();
        $this->storeTexts($page, 'fr_FR', ['title' => 'Emoji']);
        $this->storeContent($page, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($page, 'fr_FR', "texte \u{1F600} avec emojiq");

        $stored = Propel::getConnection('TheliaMain')->query('SELECT content FROM cms_page_search WHERE page_id = '.$page)->fetchColumn();
        self::assertSame('texte &#128512; avec emojiq', $stored, 'The column holds the reference.');

        $found = $this->searchRows()->search("+\u{1F600}", 'fr_FR', new \DateTimeImmutable(), 50, 0);

        self::assertContains($page, array_map(static fn ($hit): int => $hit->pageId, $found->hits));
    }

    /** The row is read by SQL: the references the models write come back as characters. */
    public function testTheReferencesOfTheColumnsAreReadAsCharacters(): void
    {
        $page = $this->storePage();
        $this->storeTexts($page, 'fr_FR', ['title' => 'T']);
        $this->storeContent($page, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($page, 'fr_FR', 'texte emojir');
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare('UPDATE cms_page_search SET content = ? WHERE page_id = ?')->execute(['texte &#128512; emojir', $page]);
        $connection->prepare('UPDATE cms_page_i18n SET title = ? WHERE id = ? AND locale = ?')->execute(['Titre &#128512;', $page, 'fr_FR']);

        $found = $this->searchRows()->search('+emojir', 'fr_FR', new \DateTimeImmutable(), 10, 0);

        self::assertSame("Titre \u{1F600}", $found->hits[0]->title);
        self::assertSame("texte \u{1F600} emojir", $found->hits[0]->content);
    }

    /** The text held is read by the port as characters: the model spelled them out as references. */
    public function testTheTextOfARowIsReadAsCharacters(): void
    {
        $page = $this->storePage();
        $this->searchRows()->index($page, 'fr_FR', 'texte');
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_search SET content = ? WHERE page_id = ?')->execute(['texte &#128512; lu', $page]);

        self::assertSame("texte \u{1F600} lu", $this->searchRows()->textOf($page, 'fr_FR'));
    }

    public function testRemovingTheRowsEmptiesThePoolOfTheModel(): void
    {
        $page = $this->storePage();
        $this->searchRows()->index($page, 'fr_FR', 'texte');
        Propel::enableInstancePooling();
        $row = CmsPageSearchQuery::create()->filterByPageId($page)->filterByLocale('fr_FR')->findOne();
        self::assertNotNull($row);
        $id = $row->getId();
        self::assertNotNull(CmsPageSearchQuery::create()->findPk($id), 'The row is in the pool.');

        $this->searchRows()->remove($page);

        self::assertNull(CmsPageSearchQuery::create()->findPk($id), 'A model read before is not served from the pool after the removal.');
    }

    protected function searchRows(): PageSearchRows
    {
        return new PropelPageSearchRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();

        return $this->pages[] = (int) $page->getId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $content = new CmsPageContent();
        $content->fromArray(['page_id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $content->save();
    }
}
