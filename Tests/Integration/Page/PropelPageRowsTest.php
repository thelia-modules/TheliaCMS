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

use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageListingContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageRowsContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageWritesContract;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageTagRows;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The pages on Thelia, through the Propel models of `cms_page` and `cms_page_i18n`. The rows of the cases are written
 * by the models, and by SQL for the stored form of four-byte characters.
 *
 * Without the instance pool of Propel for the contract: a read would otherwise give back the object written.
 */
final class PropelPageRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use CountsStatements;
    use PageListingContract;
    use PageRowsContract;
    use PageWritesContract;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    /** The models spell four-byte characters out; a read that passes them by decodes the column itself. */
    public function testFourByteCharactersStoredAsReferencesAreReadAsCharacters(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['title' => 'Titre']);
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare('UPDATE cms_page SET content_kind = ?, fields = ? WHERE id = ?')->execute(['k&#128512;', '{"a":"&#128512;"}', $id]);
        $connection->prepare('UPDATE cms_page_i18n SET title = ?, slug = ?, fixed_url = ?, chapo = ?, description = ?, meta_title = ?, meta_description = ?, og_title = ?, og_description = ?, twitter_card = ?, canonical = ?, translated_fields = ? WHERE id = ? AND locale = ?')
            ->execute(['T&#128512;', 's&#128512;', 'f&#128512;', 'C&#128512;', 'D&#128512;', 'MT&#128512;', 'MD&#128512;', 'OT&#128512;', 'OD&#128512;', 'tc&#128512;', 'https://example.test/&#128512;', '{"b":"&#128512;"}', $id, 'fr_FR']);

        $page = $this->pageRows()->find($id);
        $texts = $this->pageRows()->textsIn($id, 'fr_FR');

        self::assertSame("k\u{1F600}", $page?->contentKind);
        self::assertSame("{\"a\":\"\u{1F600}\"}", $page->fields);
        self::assertSame("T\u{1F600}", $texts->title);
        self::assertSame("s\u{1F600}", $texts->slug);
        self::assertSame("f\u{1F600}", $texts->fixedUrl);
        self::assertSame("C\u{1F600}", $texts->chapo);
        self::assertSame("D\u{1F600}", $texts->description);
        self::assertSame("MT\u{1F600}", $texts->metaTitle);
        self::assertSame("MD\u{1F600}", $texts->metaDescription);
        self::assertSame("OT\u{1F600}", $texts->ogTitle);
        self::assertSame("OD\u{1F600}", $texts->ogDescription);
        self::assertSame("tc\u{1F600}", $texts->twitterCard);
        self::assertSame("https://example.test/\u{1F600}", $texts->canonical);
        self::assertSame("{\"b\":\"\u{1F600}\"}", $texts->translatedFields);
    }

    /** The texts of several pages read by SQL: what the models spelled out as references comes back as characters. */
    public function testTheTextsOfSeveralPagesAreReadAsCharactersAndInOneStatement(): void
    {
        $id = $this->storePage();
        $other = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['title' => 'T']);
        $this->storeTexts($other, 'fr_FR', ['title' => 'U']);
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_i18n SET title = ?, slug = ?, fixed_url = ?, chapo = ?, description = ?, meta_title = ?, meta_description = ?, og_title = ?, og_description = ?, twitter_card = ?, canonical = ?, translated_fields = ? WHERE id = ? AND locale = ?')
            ->execute(['T&#128512;', 's&#128512;', 'f&#128512;', 'C&#128512;', 'D&#128512;', 'MT&#128512;', 'MD&#128512;', 'OT&#128512;', 'OD&#128512;', 'tc&#128512;', 'https://example.test/&#128512;', '{"b":"&#128512;"}', $id, 'fr_FR']);

        $texts = $this->pageRows()->textsOfPages([$id, $other])[$id]['fr_FR'];

        self::assertSame("T\u{1F600}", $texts->title);
        self::assertSame("s\u{1F600}", $texts->slug);
        self::assertSame("f\u{1F600}", $texts->fixedUrl);
        self::assertSame("C\u{1F600}", $texts->chapo);
        self::assertSame("D\u{1F600}", $texts->description);
        self::assertSame("MT\u{1F600}", $texts->metaTitle);
        self::assertSame("MD\u{1F600}", $texts->metaDescription);
        self::assertSame("OT\u{1F600}", $texts->ogTitle);
        self::assertSame("OD\u{1F600}", $texts->ogDescription);
        self::assertSame("tc\u{1F600}", $texts->twitterCard);
        self::assertSame("https://example.test/\u{1F600}", $texts->canonical);
        self::assertSame("{\"b\":\"\u{1F600}\"}", $texts->translatedFields);
        self::assertSame(0, $this->statementsFor(fn () => $this->pageRows()->textsOfPages([])));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageRows()->textsOfPages([$id, $other, 987654])));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageRows()->inTreeOrder()));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageRows()->showing([])));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageRows()->showing([1, 2, 3])));
    }

    /** The list reads by SQL too: what the models spelled out as references comes back as characters. */
    public function testTheReferencesOfAListAreReadAsCharacters(): void
    {
        $id = $this->storePage(['page_type' => 'bytes-list-contract', 'fields' => '{"a":1}']);
        $this->storeTexts($id, 'fr_FR', ['title' => 'T']);
        $this->storeContent($id, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-03-04 10:20:30']);
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare('UPDATE cms_page SET content_kind = ?, fields = ? WHERE id = ?')->execute(['k&#128512;', '{"a":"&#128512;"}', $id]);
        $connection->prepare('UPDATE cms_page_i18n SET title = ?, slug = ?, fixed_url = ?, chapo = ?, description = ?, meta_title = ?, meta_description = ?, og_title = ?, og_description = ?, twitter_card = ?, canonical = ?, translated_fields = ? WHERE id = ? AND locale = ?')
            ->execute(['T&#128512;', 's&#128512;', 'f&#128512;', 'C&#128512;', 'D&#128512;', 'MT&#128512;', 'MD&#128512;', 'OT&#128512;', 'OD&#128512;', 'tc&#128512;', 'https://example.test/&#128512;', '{"b":"&#128512;"}', $id, 'fr_FR']);

        $listed = $this->pageRows()->publishedListing('fr_FR', new PageListingFilter(pageType: 'bytes-list-contract'));

        self::assertCount(1, $listed);
        self::assertSame("k\u{1F600}", $listed[0]->page->contentKind);
        self::assertSame("{\"a\":\"\u{1F600}\"}", $listed[0]->page->fields);
        self::assertSame("T\u{1F600}", $listed[0]->texts->title);
        self::assertSame("s\u{1F600}", $listed[0]->texts->slug);
        self::assertSame("f\u{1F600}", $listed[0]->texts->fixedUrl);
        self::assertSame("C\u{1F600}", $listed[0]->texts->chapo);
        self::assertSame("D\u{1F600}", $listed[0]->texts->description);
        self::assertSame("MT\u{1F600}", $listed[0]->texts->metaTitle);
        self::assertSame("MD\u{1F600}", $listed[0]->texts->metaDescription);
        self::assertSame("OT\u{1F600}", $listed[0]->texts->ogTitle);
        self::assertSame("OD\u{1F600}", $listed[0]->texts->ogDescription);
        self::assertSame("tc\u{1F600}", $listed[0]->texts->twitterCard);
        self::assertSame("https://example.test/\u{1F600}", $listed[0]->texts->canonical);
        self::assertSame("{\"b\":\"\u{1F600}\"}", $listed[0]->texts->translatedFields);
    }

    /** The many read by SQL too: what the models spelled out as references comes back as characters. */
    public function testTheReferencesOfTheManyAreReadAsCharacters(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['title' => 'T']);
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare('UPDATE cms_page SET content_kind = ?, fields = ? WHERE id = ?')->execute(['k&#128512;', '{"a":"&#128512;"}', $id]);
        $connection->prepare('UPDATE cms_page_i18n SET title = ? WHERE id = ? AND locale = ?')->execute(['T&#128512;', $id, 'fr_FR']);

        $page = $this->pageRows()->findMany([$id])[$id] ?? null;

        self::assertSame("k\u{1F600}", $page?->contentKind);
        self::assertSame("{\"a\":\"\u{1F600}\"}", $page->fields);
        self::assertSame([$id => "T\u{1F600}"], $this->pageRows()->titlesIn([$id], 'fr_FR'));
    }

    /** One statement for the whole selection, never one per page. */
    public function testTheManyAndTheTitlesCostOneStatementWhateverTheNumberOfPages(): void
    {
        $ids = [];

        foreach (range(1, 5) as $position) {
            $ids[] = $id = $this->storePage(['position' => $position]);
            $this->storeTexts($id, 'fr_FR', ['title' => 'Page '.$position]);
        }

        self::assertSame(1, $this->statementsFor(fn () => $this->pageRows()->findMany($ids)));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageRows()->titlesIn($ids, 'fr_FR')));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageRows()->findMany($ids, 'fr_FR')), 'Ordered by title: still one.');
        self::assertSame(0, $this->statementsFor(fn () => $this->pageRows()->findMany([])));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageRows()->titlesIn([], 'fr_FR')));
    }

    /** The pool of a site is on: an object modified and never saved stays in it, and the read gives the table. */
    public function testAPageModifiedInMemoryAndNeverSavedIsReadAsTheTableHoldsIt(): void
    {
        $id = $this->storePage(['visible' => 1, 'page_type' => 'saved']);
        $this->storeTexts($id, 'fr_FR', ['title' => 'Enregistré']);
        Propel::enableInstancePooling();

        $page = CmsPageQuery::create()->findPk($id);
        self::assertNotNull($page);
        $page->setVisible(0)->setPageType('unsaved');
        $page->setLocale('fr_FR')->setTitle('Jamais enregistré');

        self::assertSame(1, $this->pageRows()->find($id)?->visible);
        self::assertSame('saved', $this->pageRows()->find($id)->pageType);
        self::assertSame('Enregistré', $this->pageRows()->textsIn($id, 'fr_FR')->title);
    }

    /** The models spell four-byte characters out on the way in; the writes of the port, by SQL, do it themselves. */
    public function testFourByteCharactersAreWrittenAsReferencesAndReadBackAsCharacters(): void
    {
        $emoji = "\u{1F600}";
        $id = $this->pageRows()->create(new NewPage(contentKind: 'k'.$emoji, fields: '{"a":"'.$emoji.'"}'));
        $afterCreation = Propel::getConnection('TheliaMain')->prepare('SELECT content_kind, fields FROM cms_page WHERE id = ?');
        $afterCreation->execute([$id]);
        self::assertSame(['content_kind' => 'k&#128512;', 'fields' => '{"a":"&#128512;"}'], $afterCreation->fetch(\PDO::FETCH_ASSOC));
        $this->pageRows()->saveSettings($id, new PageSettings(0, 'default', 1, 1, '{"b":"'.$emoji.'"}', null, null, null, null, null));
        $afterSettings = Propel::getConnection('TheliaMain')->prepare('SELECT fields FROM cms_page WHERE id = ?');
        $afterSettings->execute([$id]);
        self::assertSame('{"b":"&#128512;"}', $afterSettings->fetchColumn());
        $this->pageRows()->writeFields($id, '{"w":"'.$emoji.'"}', null);
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'T'.$emoji, 's'.$emoji, 'f'.$emoji, 'C'.$emoji, 'D'.$emoji, 'MT'.$emoji, 'MD'.$emoji, 'OT'.$emoji, 'OD'.$emoji, null, 'tc'.$emoji, 'https://example.test/'.$emoji, 0, 0, '{"c":"'.$emoji.'"}'), null);
        $this->pageRows()->writeSlug($id, 'en_US', 'slug'.$emoji);

        $connection = Propel::getConnection('TheliaMain');
        $page = $connection->prepare('SELECT content_kind, fields FROM cms_page WHERE id = ?');
        $page->execute([$id]);
        $texts = $connection->prepare('SELECT title, slug, fixed_url, chapo, description, meta_title, meta_description, og_title, og_description, twitter_card, canonical, translated_fields FROM cms_page_i18n WHERE id = ? AND locale = ?');
        $texts->execute([$id, 'fr_FR']);
        $slug = $connection->prepare('SELECT slug FROM cms_page_i18n WHERE id = ? AND locale = ?');
        $slug->execute([$id, 'en_US']);

        // The raw table holds the references, as a site stores them.
        self::assertSame(['content_kind' => 'k&#128512;', 'fields' => '{"w":"&#128512;"}'], $page->fetch(\PDO::FETCH_ASSOC));
        self::assertSame([
            'title' => 'T&#128512;', 'slug' => 's&#128512;', 'fixed_url' => 'f&#128512;', 'chapo' => 'C&#128512;', 'description' => 'D&#128512;',
            'meta_title' => 'MT&#128512;', 'meta_description' => 'MD&#128512;', 'og_title' => 'OT&#128512;', 'og_description' => 'OD&#128512;',
            'twitter_card' => 'tc&#128512;', 'canonical' => 'https://example.test/&#128512;', 'translated_fields' => '{"c":"&#128512;"}',
        ], $texts->fetch(\PDO::FETCH_ASSOC));
        self::assertSame('slug&#128512;', $slug->fetchColumn());
        self::assertSame('k'.$emoji, $this->pageRows()->find($id)?->contentKind);
        self::assertSame('T'.$emoji, $this->pageRows()->textsIn($id, 'fr_FR')->title);
        self::assertSame('slug'.$emoji, $this->pageRows()->textsIn($id, 'en_US')->slug);
    }

    /** The instance pool of a site is on: a model read before a write does not hold the values of before. */
    public function testAModelReadBeforeAWriteOfThePortIsReadAsTheTableHoldsItAfter(): void
    {
        $id = $this->pageRows()->create(new NewPage(visible: 1, position: 1));
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'Avant'), null);
        Propel::enableInstancePooling();
        CmsPageQuery::create()->findPk($id)?->setLocale('fr_FR')->getTitle();

        $this->pageRows()->saveSettings($id, new PageSettings(3, 'recipe', 0, 1, null, null, null, null, null, 8));
        $this->pageRows()->arrange([new \OpenStudio\CmsBundle\Page\Storage\PagePlace($id, 3, 6)], 8);
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'Après'), 8);
        $this->pageRows()->moveToBin([$id], 8);

        $model = CmsPageQuery::create()->findPk($id);

        self::assertSame([3, 6, 0, 'recipe'], [$model?->getParent(), $model?->getPosition(), $model?->getVisible(), $model?->getPageType()]);
        self::assertNotNull($model?->getDeletedAt());
        self::assertSame('Après', $model->setLocale('fr_FR')->getTitle());
    }

    /** A tag that does not exist is refused by the key, with the pool on, and the page is read as it was. */
    public function testAnOverwriteWritesFourByteCharactersAsReferencesAndEmptiesThePool(): void
    {
        $emoji = "\u{1F600}";
        $id = $this->pageRows()->create(new NewPage(visible: 1, position: 1));
        Propel::enableInstancePooling();
        CmsPageQuery::create()->findPk($id)?->getPosition();

        $this->pageRows()->overwrite($id, new NewPage(position: 7, visible: 0, model: 2, contentKind: 'kind', fields: '{"a":"'.$emoji.'"}'), 3);

        $raw = Propel::getConnection('TheliaMain')->prepare('SELECT fields FROM cms_page WHERE id = ?');
        $raw->execute([$id]);
        self::assertSame('{"a":"&#128512;"}', $raw->fetchColumn(), 'The raw table holds the references.');
        self::assertSame('{"a":"'.$emoji.'"}', $this->pageRows()->find($id)?->fields);
        $model = CmsPageQuery::create()->findPk($id);
        self::assertSame([7, 0, 2, 'kind'], [$model?->getPosition(), $model?->getVisible(), $model?->getModel(), $model?->getContentKind()], 'A model read before holds the values of after.');
    }

    public function testATagThatDoesNotExistIsRefusedAndLeavesNothingInThePool(): void
    {
        $tag = $this->aTag();
        $id = $this->pageRows()->create(new NewPage(tagId: $tag, pageType: 'article'));
        $other = $this->pageRows()->create(new NewPage(tagId: $tag));
        $before = $this->pageRows()->count();
        Propel::enableInstancePooling();
        CmsPageQuery::create()->findPk($id);
        CmsPageQuery::create()->findPk($other);

        foreach ([
            fn () => $this->pageRows()->create(new NewPage(tagId: 987654)),
            fn () => $this->pageRows()->saveSettings($id, new PageSettings(0, 'recipe', 0, 1, null, null, 987654, null, null, 5)),
            fn () => $this->pageRows()->setTag([$id, $other], 987654, 5),
            fn () => $this->pageRows()->overwrite($id, new NewPage(pageType: 'recipe', model: 2, contentKind: 'guide', tagId: 987654), 5),
        ] as $refused) {
            try {
                $refused();
                self::fail('A tag that does not exist was accepted.');
            } catch (\Throwable $throwable) {
                self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $throwable);
            }
        }

        self::assertSame($before, $this->pageRows()->count());

        foreach ([$id, $other] as $pageId) {
            $model = CmsPageQuery::create()->findPk($pageId);
            self::assertSame($tag, $model?->getTagId());
            self::assertSame($tag, $this->pageRows()->find($pageId)?->tagId);
        }

        self::assertSame('article', CmsPageQuery::create()->findPk($id)->getPageType());
        self::assertNull($this->pageRows()->find($id)?->updatedBy);
    }

    protected function pageRows(): PageRows
    {
        return new PropelPageRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();

        return (int) $page->getId();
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

    protected function aTag(): int
    {
        return (new PropelPageTagRows())->add('Étiquette de contrat '.++$this->lastTag.uniqid(), null, null)->id;
    }
}
