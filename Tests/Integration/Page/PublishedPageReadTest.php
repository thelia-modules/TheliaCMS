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

use OpenStudio\CmsBundle\Menu\MenuTargetIssue;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Zone\HeaderZoneReader;
use Propel\Runtime\Propel;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\PropelPageTypeRows;
use TheliaCMS\Seo\CmsPageSeoElement;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * What the site serves of a page, read through the ports of the storage (lot J1a): the published snapshot, the draft
 * of a preview, what a visitor can reach, the languages a page is published in, the menu entry, the zone of the header
 * and the head of a page. The rows are written by the models and by SQL; the services read the table.
 */
final class PublishedPageReadTest extends CmsIntegrationTestCase
{
    public function testAPageIsServedAsItsPublishedSnapshotWithItsTextsAndItsFlags(): void
    {
        $page = $this->createPage('Page servie', html: '<p>Publié</p>');
        $this->setTexts($page, [
            'chapo' => 'Chapeau', 'description' => 'Description', 'meta_title' => 'Titre meta', 'meta_description' => 'Description meta',
            'og_title' => 'Titre social', 'og_description' => 'Description sociale', 'twitter_card' => 'summary_large_image',
            'canonical' => 'https://example.test/canonique', 'noindex' => 1, 'nofollow' => 1,
        ]);
        $this->sql('UPDATE cms_page_content SET draft_html = ?, draft_provenance = ?, published_provenance = ?, updated_at = ? WHERE page_id = ?', ['<p>Brouillon</p>', 'draft-mark', 'published-mark', '2030-01-01 00:00:00', $page->getId()]);

        $published = $this->find($page);

        self::assertSame('Page servie', $published->title);
        self::assertStringContainsString('Publié', $published->html);
        self::assertStringNotContainsString('Brouillon', $published->html);
        self::assertSame('published-mark', $published->provenance);
        self::assertSame('Chapeau', $published->chapo);
        self::assertSame('Description', $published->description);
        self::assertSame('Titre meta', $published->metaTitle);
        self::assertSame('Description meta', $published->metaDescription);
        self::assertSame('Titre social', $published->ogTitle);
        self::assertSame('Description sociale', $published->ogDescription);
        self::assertSame('summary_large_image', $published->twitterCard);
        self::assertSame('https://example.test/canonique', $published->canonical);
        self::assertTrue($published->noindex);
        self::assertTrue($published->nofollow);
        self::assertSame($this->column('cms_page_content', 'published_at', $page), $published->publishedAt?->format('Y-m-d H:i:s'), 'The date of the publication, not the one of the last write.');
        self::assertNotSame('2030-01-01 00:00:00', $published->publishedAt?->format('Y-m-d H:i:s'));
    }

    public function testTheTwoRobotsFlagsAreEachInTheirOwnColumn(): void
    {
        $page = $this->createPage('Page indexable');
        $this->setTexts($page, ['noindex' => 1, 'nofollow' => 0]);
        self::assertSame([true, false], [$this->find($page)->noindex, $this->find($page)->nofollow]);

        $this->setTexts($page, ['noindex' => 0, 'nofollow' => 1]);
        self::assertSame([false, true], [$this->find($page)->noindex, $this->find($page)->nofollow]);
    }

    public function testTheTagOfAPageIsServedWithItsColors(): void
    {
        $tag = $this->getService(PageTagWriter::class)->add('Recette lue', PageTagColor::of('#007040', '#d8e480'));
        $page = $this->createPage('Page étiquetée');
        $this->sql('UPDATE cms_page SET tag_id = ? WHERE id = ?', [$tag->id, $page->getId()]);

        $published = $this->find($page);

        self::assertSame('Recette lue', $published->tag);
        self::assertSame('#007040', $published->tagColor);
        self::assertSame('#d8e480', $published->tagTextColor);
        self::assertNull($this->find($this->createPage('Page sans étiquette'))->tag);
    }

    public function testTheFieldsOfThePageAndOfTheLanguageAreServedInThePublishedPageAndInTheDraft(): void
    {
        (new PropelPageTypeRows())->writeFields('readrecipe', json_encode([
            ['code' => 'servings', 'kind' => 'integer', 'labels' => ['fr_FR' => 'Personnes'], 'min' => 1, 'max' => 20],
            ['code' => 'origin', 'kind' => 'text', 'labels' => ['fr_FR' => 'Origine'], 'translated' => true],
        ], \JSON_THROW_ON_ERROR));
        $page = $this->createPage('Page à champs');
        $this->sql('UPDATE cms_page SET page_type = ?, fields = ? WHERE id = ?', ['readrecipe', '{"servings":4}', $page->getId()]);
        $this->setTexts($page, ['translated_fields' => '{"origin":"France"}']);

        self::assertSame(['servings' => 4, 'origin' => 'France'], $this->find($page)->fields);
        self::assertSame(['servings' => 4, 'origin' => 'France'], $this->draft($page)->fields);
        self::assertSame('readrecipe', $this->find($page)->pageType);
        self::assertSame('readrecipe', $this->draft($page)->pageType);
    }

    public function testAPageOutOfItsRulesIsServedToNobody(): void
    {
        $now = new \DateTimeImmutable();
        $cases = [
            'hidden' => 'visible = 0',
            'in the bin' => "deleted_at = '".$now->format('Y-m-d H:i:s')."'",
            'a model' => 'model = 1',
            'before its date' => "publish_at = '".$now->modify('+1 day')->format('Y-m-d H:i:s')."'",
            'after its removal' => "unpublish_at = '".$now->modify('-1 day')->format('Y-m-d H:i:s')."'",
        ];

        foreach ($cases as $reason => $set) {
            $page = $this->createPage('Page '.$reason);
            self::assertNotNull($this->repository()->find((int) $page->getId(), $this->locale()), $reason.': served before');
            $this->sql('UPDATE cms_page SET '.$set.' WHERE id = ?', [$page->getId()]);

            self::assertNull($this->repository()->find((int) $page->getId(), $this->locale()), $reason);
            self::assertFalse($this->repository()->isReachable((int) $page->getId(), $this->locale()), $reason);
        }
    }

    public function testAPageIsReachableInTheLanguagesItIsPublishedInOnly(): void
    {
        $page = $this->createPage('Page en une langue');
        $other = 'fr_FR' === $this->locale() ? 'en_US' : 'fr_FR';

        self::assertTrue($this->repository()->isReachable((int) $page->getId(), $this->locale()));
        self::assertFalse($this->repository()->isReachable((int) $page->getId(), $other));
        self::assertNull($this->repository()->find((int) $page->getId(), $other));
        self::assertSame([$this->locale()], $this->repository()->publishedLocales((int) $page->getId()));
    }

    public function testADraftOnlyLanguageIsNotPublished(): void
    {
        $page = $this->createPage('Page à demi publiée');
        $this->sql('UPDATE cms_page_content SET published_html = NULL WHERE page_id = ?', [$page->getId()]);

        self::assertNull($this->repository()->find((int) $page->getId(), $this->locale()), 'A date without a HTML is not served.');
        self::assertFalse($this->repository()->isReachable((int) $page->getId(), $this->locale()));

        $this->sql('UPDATE cms_page_content SET published_html = ?, published_at = NULL WHERE page_id = ?', ['<p>x</p>', $page->getId()]);

        self::assertNull($this->repository()->find((int) $page->getId(), $this->locale()), 'A HTML without a date is not served.');
        self::assertFalse($this->repository()->isReachable((int) $page->getId(), $this->locale()));
    }

    public function testThePublishedLanguagesAreThoseWithAPublicationDateInOrder(): void
    {
        $page = $this->createPage('Page en trois langues');
        foreach (['xx_ZZ' => true, 'xx_AA' => true, 'xx_MM' => false] as $locale => $published) {
            $this->sql('INSERT INTO cms_page_content (page_id, locale, draft_version, published_at) VALUES (?, ?, 0, ?)', [$page->getId(), $locale, $published ? '2026-03-04 10:20:30' : null]);
        }

        $locales = $this->repository()->publishedLocales((int) $page->getId());
        $expected = [$this->locale(), 'xx_AA', 'xx_ZZ'];
        sort($expected);

        self::assertSame($expected, $locales);
        self::assertSame([], $this->repository()->publishedLocales((int) $page->getId() + 100000));
    }

    public function testTheDraftIsServedMarkedForNoRobotAndNotFromThePublishedSnapshot(): void
    {
        $page = $this->createPage('Page en révision', html: '<p>Publié</p>');
        $this->setTexts($page, ['meta_title' => 'Titre meta', 'chapo' => 'Chapeau', 'noindex' => 0, 'nofollow' => 0]);
        $this->sql('UPDATE cms_page_content SET draft_html = ?, draft_provenance = ?, published_provenance = ? WHERE page_id = ?', ['<p>Brouillon</p>', 'draft-mark', 'published-mark', $page->getId()]);
        $this->sql('UPDATE cms_page SET title_band = 0 WHERE id = ?', [$page->getId()]);

        $draft = $this->draft($page);

        self::assertSame('<p>Brouillon</p>', $draft->html);
        self::assertSame('draft-mark', $draft->provenance);
        self::assertTrue($draft->noindex);
        self::assertTrue($draft->nofollow);
        self::assertSame('Titre meta', $draft->metaTitle);
        self::assertSame('Chapeau', $draft->chapo);
        self::assertFalse($draft->titleBand);
        self::assertSame('Page en révision', $draft->title);
    }

    public function testTheDraftOfAnUnpublishedPageIsServedAndTheOneOfAPageInTheBinIsNot(): void
    {
        $page = $this->createPage('Brouillon seul', published: false);
        $tag = $this->getService(PageTagWriter::class)->add('Étiquette du brouillon', PageTagColor::of('#007040'));
        $this->sql('UPDATE cms_page SET tag_id = ? WHERE id = ?', [$tag->id, $page->getId()]);

        self::assertSame('Étiquette du brouillon', $this->draft($page)->tag);
        self::assertSame('#007040', $this->draft($page)->tagColor);

        $this->sql('UPDATE cms_page_content SET draft_html = NULL WHERE page_id = ?', [$page->getId()]);
        self::assertNull($this->repository()->draft((int) $page->getId(), $this->locale()), 'No draft, nothing to preview.');

        $this->sql('UPDATE cms_page_content SET draft_html = ? WHERE page_id = ?', ['<p>x</p>', $page->getId()]);
        $this->sql('UPDATE cms_page SET deleted_at = ? WHERE id = ?', ['2026-03-04 10:20:30', $page->getId()]);
        self::assertNull($this->repository()->draft((int) $page->getId(), $this->locale()), 'A page in the bin has no preview.');
    }

    public function testTheDraftOfAPageInAnotherLanguageIsNotTheOneOfThisLanguage(): void
    {
        $page = $this->createPage('Brouillon en une langue');
        $this->setTexts($page, ['title' => 'Titre de cette langue']);

        self::assertSame('Titre de cette langue', $this->draft($page)->title);
        self::assertNull($this->repository()->draft((int) $page->getId(), 'xx_ZZ'));
    }

    public function testAMenuEntryToAPageTellsItsTitleItsAddressAndWhyItIsUnusable(): void
    {
        $page = $this->createPage('Page du menu');
        $resolver = $this->getService(MenuTargetResolver::class);

        $resolved = $resolver->resolve($this->entry((int) $page->getId()), $this->locale());
        self::assertTrue($resolved->isUsable());
        self::assertSame('Page du menu', $resolved->label);

        $this->sql('UPDATE cms_page_content SET published_at = NULL WHERE page_id = ?', [$page->getId()]);
        $offline = $resolver->resolve($this->entry((int) $page->getId()), $this->locale());
        self::assertSame(MenuTargetIssue::TargetOffline, $offline->issue);
        self::assertSame('Page du menu', $offline->targetTitle);

        $this->sql('UPDATE cms_page_i18n SET title = ? WHERE id = ?', ['  Titre à rogner  ', $page->getId()]);
        self::assertSame('Titre à rogner', $resolver->resolve($this->entry((int) $page->getId()), $this->locale())->targetTitle, 'The title is trimmed.');
        self::assertSame('', (string) $resolver->resolve($this->entry((int) $page->getId()), 'xx_ZZ')->targetTitle, 'Another language has its own title.');

        $this->sql('UPDATE cms_page SET deleted_at = ? WHERE id = ?', ['2026-03-04 10:20:30', $page->getId()]);
        self::assertSame(MenuTargetIssue::TargetMissing, $resolver->resolve($this->entry((int) $page->getId()), $this->locale())->issue, 'A page in the bin is missing.');
        self::assertSame(MenuTargetIssue::TargetMissing, $resolver->resolve($this->entry((int) $page->getId() + 100000), $this->locale())->issue);
    }

    public function testTheHeaderZoneIsTheBlankedPublishedHtmlOfTheZoneInTheLanguage(): void
    {
        $zone = $this->ensuredZone();
        $reader = $this->getService(HeaderZoneReader::class);
        $this->sql('DELETE FROM cms_page_content WHERE page_id = ?', [$zone->getId()]);
        $this->sql('INSERT INTO cms_page_content (page_id, locale, draft_version, published_at, published_html) VALUES (?, ?, 0, ?, ?)', [$zone->getId(), $this->locale(), '2026-03-04 10:20:30', '<p>Zone</p>']);

        self::assertSame('<p>Zone</p>', $reader->publishedHtml($this->locale()));
        self::assertNull($reader->publishedHtml('xx_ZZ'));

        foreach (['', "  \n "] as $blank) {
            $this->sql('UPDATE cms_page_content SET published_html = ? WHERE page_id = ?', [$blank, $zone->getId()]);
            self::assertNull($reader->publishedHtml($this->locale()), 'A blank zone draws nothing: '.json_encode($blank));
        }
    }

    public function testTheHeadOfAPageReadsItsTitleItsMetaAndItsParent(): void
    {
        $parent = $this->createPage('Parent du chemin');
        $child = $this->createPage('Enfant du chemin', parent: (int) $parent->getId());
        $this->setTexts($child, ['meta_title' => 'Titre meta enfant', 'meta_description' => 'Description meta enfant']);
        $seo = $this->getService(CmsPageSeoElement::class);
        $id = (int) $child->getId();

        self::assertSame('Titre meta enfant', $seo->getSeoPageTitle($id));
        self::assertSame('Description meta enfant', $seo->getSeoPageDesc($id));
        self::assertSame('Enfant du chemin', $seo->getSeoPageH1($id, TheliaCMS::PAGE_VIEW));
        self::assertStringContainsString('"name":"Enfant du chemin"', $seo->getSeoMicroData($id, TheliaCMS::PAGE_VIEW));
        self::assertStringContainsString('"description":"Description meta enfant"', $seo->getSeoMicroData($id, TheliaCMS::PAGE_VIEW));
        self::assertSame(['Parent du chemin', 'Enfant du chemin'], array_column($seo->getSeoBreadcrumb($id), 'title'));

        $this->setTexts($child, ['meta_title' => null, 'meta_description' => null]);
        self::assertSame('Enfant du chemin', $seo->getSeoPageTitle($id), 'Without a meta title, the title.');
        self::assertNotSame('Enfant du chemin', $seo->getSeoPageDesc($id), 'The description is never the title.');
        self::assertSame('', $seo->getSeoMicroData(0, TheliaCMS::PAGE_VIEW), 'No page, nothing to describe.');
        self::assertSame([], $seo->getSeoBreadcrumb(0));
    }

    private function repository(): PublishedPageRepository
    {
        return $this->getService(PublishedPageRepository::class);
    }

    private function find(CmsPage $page): PublishedPage
    {
        $published = $this->repository()->find((int) $page->getId(), $this->locale());
        self::assertNotNull($published);

        return $published;
    }

    private function draft(CmsPage $page): PublishedPage
    {
        $draft = $this->repository()->draft((int) $page->getId(), $this->locale());
        self::assertNotNull($draft);

        return $draft;
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    private function setTexts(CmsPage $page, array $columns): void
    {
        $row = Propel::getConnection('TheliaMain')->prepare('SELECT COUNT(*) FROM cms_page_i18n WHERE id = ? AND locale = ?');
        $row->execute([$page->getId(), $this->locale()]);

        if (0 === (int) $row->fetchColumn()) {
            $this->sql('INSERT INTO cms_page_i18n (id, locale) VALUES (?, ?)', [$page->getId(), $this->locale()]);
        }

        foreach ($columns as $column => $value) {
            $this->sql('UPDATE cms_page_i18n SET '.$column.' = ? WHERE id = ? AND locale = ?', [$value, $page->getId(), $this->locale()]);
        }
    }

    private function entry(int $pageId): StoredMenuEntry
    {
        return new StoredMenuEntry(1, 1, 0, 0, 'page', $pageId, null, false, true, [], null, null);
    }

    /**
     * @param list<mixed> $parameters
     */
    private function sql(string $sql, array $parameters = []): void
    {
        Propel::getConnection('TheliaMain')->prepare($sql)->execute($parameters);
        CmsPageTableMap::clearInstancePool();
        CmsPageContentTableMap::clearInstancePool();
    }

    private function column(string $table, string $column, CmsPage $page): ?string
    {
        $statement = Propel::getConnection('TheliaMain')->prepare(\sprintf('SELECT %s FROM %s WHERE %s = ?', $column, $table, 'cms_page' === $table ? 'id' : 'page_id'));
        $statement->execute([$page->getId()]);
        $value = $statement->fetchColumn();

        return \is_string($value) ? $value : null;
    }
}
