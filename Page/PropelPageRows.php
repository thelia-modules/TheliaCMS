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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Page\Storage\IndexablePageLocale;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\NextScheduledDates;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Propel;
use TheliaCMS\Model\CmsPageI18nQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\Map\CmsPageI18nTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;

/**
 * The pages through the Propel models of `cms_page` and `cms_page_i18n`, which spell out four-byte characters on the
 * way in (EncodesSupplementaryCharacters).
 *
 * Every read selects the columns, as an array: it never gives back the object an earlier save left in the instance
 * pool (which a refused write can leave modified), and it passes the guard of the models by, so each text column is
 * decoded here by SupplementaryCharacters::fromNumericReferences().
 *
 * Every write is one SQL statement (the key to the page, the one of the tag, refuses it whole): no object is built,
 * so none is left in the instance pool with the values a refused write carried, and a text column is encoded here by
 * SupplementaryCharacters::toNumericReferences() as the guard of the models would. The pool of both models is
 * emptied after a write: an object read before it would hold the values of before.
 */
final readonly class PropelPageRows implements PageRows
{
    private const array PAGE_COLUMNS = ['Id', 'Parent', 'Position', 'Visible', 'PageType', 'Model', 'ContentKind', 'TitleBand', 'Fields', 'ImageId', 'TagId', 'PublishAt', 'UnpublishAt', 'DeletedAt', 'CreatedBy', 'UpdatedBy', 'CreatedAt', 'UpdatedAt'];

    public function find(int $id): ?StoredPage
    {
        /** @var array<string, mixed>|null $row */
        $row = CmsPageQuery::create()
            ->filterById($id)
            ->select(self::PAGE_COLUMNS)
            ->findOne();

        return \is_array($row) ? $this->page($row) : null;
    }

    public function findMany(array $ids, ?string $orderedByTitleIn = null): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        if (null !== $orderedByTitleIn) {
            return $this->orderedByTitle($ids, $orderedByTitleIn);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = CmsPageQuery::create()
            ->filterById($ids, Criteria::IN)
            ->orderById()
            ->select(self::PAGE_COLUMNS)
            ->find()
            ->toArray();

        $pages = [];

        foreach ($rows as $row) {
            $page = $this->page($row);
            $pages[$page->id] = $page;
        }

        return $pages;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, StoredPage>
     */
    private function orderedByTitle(array $ids, string $locale): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT p.id AS Id, p.parent AS Parent, p.position AS Position, p.visible AS Visible, p.page_type AS PageType, p.model AS Model,'
            .' p.content_kind AS ContentKind, p.title_band AS TitleBand, p.fields AS Fields, p.image_id AS ImageId, p.tag_id AS TagId,'
            .' p.publish_at AS PublishAt, p.unpublish_at AS UnpublishAt, p.deleted_at AS DeletedAt, p.created_by AS CreatedBy,'
            .' p.updated_by AS UpdatedBy, p.created_at AS CreatedAt, p.updated_at AS UpdatedAt'
            .' FROM cms_page p LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = ?'
            .' WHERE p.id IN ('.implode(',', array_map(intval(...), $ids)).') ORDER BY i.title, p.id'
        );
        $statement->execute([$locale]);

        $pages = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $page = $this->page($row);
            $pages[$page->id] = $page;
        }

        return $pages;
    }

    public function titlesIn(array $ids, string $locale): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT p.id, i.title FROM cms_page p LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = ?'
            .' WHERE p.id IN ('.implode(',', array_map(intval(...), $ids)).') ORDER BY p.id'
        );
        $statement->execute([$locale]);

        $titles = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $titles[(int) $row['id']] = self::text($row['title']);
        }

        return $titles;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function page(array $row): StoredPage
    {
        return new StoredPage(
            (int) $row['Id'],
            (int) $row['Parent'],
            (int) $row['Position'],
            (int) $row['Visible'],
            (string) self::text($row['PageType']),
            (int) $row['Model'],
            self::text($row['ContentKind']),
            (int) $row['TitleBand'],
            self::text($row['Fields']),
            self::number($row['ImageId']),
            self::number($row['TagId']),
            self::date($row['PublishAt']),
            self::date($row['UnpublishAt']),
            self::date($row['DeletedAt']),
            self::number($row['CreatedBy']),
            self::number($row['UpdatedBy']),
            self::date($row['CreatedAt']),
            self::date($row['UpdatedAt']),
        );
    }

    public function textsIn(int $id, string $locale): StoredPageTexts
    {
        /** @var array<string, mixed>|null $row */
        $row = CmsPageI18nQuery::create()
            ->filterById($id)
            ->filterByLocale($locale)
            ->select(['Title', 'Slug', 'FixedUrl', 'Chapo', 'Description', 'MetaTitle', 'MetaDescription', 'OgTitle', 'OgDescription', 'OgImageId', 'TwitterCard', 'Canonical', 'Noindex', 'Nofollow', 'TranslatedFields'])
            ->findOne();

        if (!\is_array($row)) {
            return new StoredPageTexts($locale);
        }

        return new StoredPageTexts(
            $locale,
            self::text($row['Title']),
            self::text($row['Slug']),
            self::text($row['FixedUrl']),
            self::text($row['Chapo']),
            self::text($row['Description']),
            self::text($row['MetaTitle']),
            self::text($row['MetaDescription']),
            self::text($row['OgTitle']),
            self::text($row['OgDescription']),
            self::number($row['OgImageId']),
            self::text($row['TwitterCard']),
            self::text($row['Canonical']),
            (int) $row['Noindex'],
            (int) $row['Nofollow'],
            self::text($row['TranslatedFields']),
        );
    }

    public function publishedListing(string $locale, PageListingFilter $filter = new PageListingFilter()): array
    {
        if ([] === $filter->ids) {
            return [];
        }

        $where = ['p.deleted_at IS NULL', 'p.visible = 1', 'p.model = 0', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];
        $bindings = ['locale' => $locale, 'content_locale' => $locale];

        if (null !== $filter->pageType) {
            $where[] = 'p.page_type = :page_type';
            $bindings['page_type'] = $filter->pageType;
        }

        if (null !== $filter->tagId) {
            $where[] = 'p.tag_id = :tag_id';
            $bindings['tag_id'] = $filter->tagId;
        }

        if (null !== $filter->ids) {
            $where[] = 'p.id IN ('.implode(',', array_map(intval(...), $filter->ids)).')';
        }

        if (null !== $filter->titleContains) {
            // The column holds a four-byte character as a reference: the part asked for is written the same way.
            $part = (string) SupplementaryCharacters::toNumericReferences($filter->titleContains);
            $where[] = 'i.title LIKE :title';
            $bindings['title'] = '%'.addcslashes($part, '%_\\').'%';
        }

        if (null !== $filter->excludingId) {
            $where[] = 'p.id <> :excluded';
            $bindings['excluded'] = $filter->excludingId;
        }

        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT p.id, p.parent, p.position, p.visible, p.page_type, p.model, p.content_kind, p.title_band, p.fields, p.image_id, p.tag_id,'
            .' p.publish_at, p.unpublish_at, p.deleted_at, p.created_by, p.updated_by, p.created_at, p.updated_at,'
            .' i.title, i.slug, i.fixed_url, i.chapo, i.description, i.meta_title, i.meta_description, i.og_title, i.og_description,'
            .' i.og_image_id, i.twitter_card, i.canonical, i.noindex, i.nofollow, i.translated_fields, c.published_at AS content_published_at'
            .' FROM cms_page p'
            .' INNER JOIN cms_page_content c ON c.page_id = p.id AND c.locale = :content_locale'
            .' LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = :locale'
            .' WHERE '.implode(' AND ', $where).' ORDER BY p.id'
        );
        $statement->execute($bindings);

        $listed = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $listed[] = new ListedPage(
                new StoredPage(
                    (int) $row['id'],
                    (int) $row['parent'],
                    (int) $row['position'],
                    (int) $row['visible'],
                    (string) self::text($row['page_type']),
                    (int) $row['model'],
                    self::text($row['content_kind']),
                    (int) $row['title_band'],
                    self::text($row['fields']),
                    self::number($row['image_id']),
                    self::number($row['tag_id']),
                    self::date($row['publish_at']),
                    self::date($row['unpublish_at']),
                    self::date($row['deleted_at']),
                    self::number($row['created_by']),
                    self::number($row['updated_by']),
                    self::date($row['created_at']),
                    self::date($row['updated_at']),
                ),
                new StoredPageTexts(
                    $locale,
                    self::text($row['title']),
                    self::text($row['slug']),
                    self::text($row['fixed_url']),
                    self::text($row['chapo']),
                    self::text($row['description']),
                    self::text($row['meta_title']),
                    self::text($row['meta_description']),
                    self::text($row['og_title']),
                    self::text($row['og_description']),
                    self::number($row['og_image_id']),
                    self::text($row['twitter_card']),
                    self::text($row['canonical']),
                    (int) $row['noindex'],
                    (int) $row['nofollow'],
                    self::text($row['translated_fields']),
                ),
                self::date($row['content_published_at']),
            );
        }

        return $listed;
    }

    public function childrenOf(array $parents, bool $inBin = true): array
    {
        if ([] === $parents) {
            return [];
        }

        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT id FROM cms_page WHERE parent IN ('.implode(',', array_map(intval(...), $parents)).')'.($inBin ? '' : ' AND deleted_at IS NULL').' ORDER BY id'
        );
        $statement->execute();

        return array_map(intval(...), $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function indexableLocales(array $locales): array
    {
        if ([] === $locales) {
            return [];
        }

        $marks = implode(',', array_fill(0, \count($locales), '?'));
        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT p.id, c.locale, c.published_at, p.publish_at, p.unpublish_at'
            .' FROM cms_page p'
            .' INNER JOIN cms_page_content c ON c.page_id = p.id'
            .' LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = c.locale'
            .' WHERE p.deleted_at IS NULL AND p.visible = 1 AND p.model = 0'
            .' AND c.locale IN ('.$marks.') AND c.published_at IS NOT NULL AND c.published_html IS NOT NULL'
            .' AND COALESCE(i.noindex, 0) = 0 ORDER BY p.id, c.locale'
        );
        $statement->execute($locales);

        $rows = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $rows[] = new IndexablePageLocale(
                (int) $row['id'],
                (string) $row['locale'],
                StoredTime::read((string) $row['published_at']),
                self::date($row['publish_at']),
                self::date($row['unpublish_at']),
            );
        }

        return $rows;
    }

    public function nextScheduledDates(\DateTimeInterface $after): NextScheduledDates
    {
        $bound = StoredTime::of($after);
        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT MIN(CASE WHEN publish_at > :after THEN publish_at END) AS next_publication,'
            .' MIN(CASE WHEN unpublish_at > :after_removal THEN unpublish_at END) AS next_removal'
            .' FROM cms_page WHERE deleted_at IS NULL AND visible = 1 AND model = 0'
        );
        $statement->execute(['after' => $bound, 'after_removal' => $bound]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return \is_array($row)
            ? new NextScheduledDates(self::date($row['next_publication']), self::date($row['next_removal']))
            : new NextScheduledDates(null, null);
    }

    public function count(): int
    {
        return (int) CmsPageQuery::create()->count();
    }

    public function ordinaryChildrenOf(int $parent): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = CmsPageQuery::create()
            ->filterByParent($parent)
            ->filterByDeletedAt(null, Criteria::ISNULL)
            ->filterByModel(0)
            ->orderByPosition()
            ->orderById()
            ->select(self::PAGE_COLUMNS)
            ->find()
            ->toArray();

        return array_map($this->page(...), $rows);
    }

    public function binnedBefore(\DateTimeInterface $cutoff): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = CmsPageQuery::create()
            ->filterByDeletedAt(StoredTime::of($cutoff), Criteria::LESS_THAN)
            ->orderByDeletedAt()
            ->orderById()
            ->select(self::PAGE_COLUMNS)
            ->find()
            ->toArray();

        return array_map($this->page(...), $rows);
    }

    public function textsOfPages(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = CmsPageI18nQuery::create()
            ->filterById($ids, Criteria::IN)
            ->orderById()
            ->orderByLocale()
            ->select(['Id', 'Locale', 'Title', 'Slug', 'FixedUrl', 'Chapo', 'Description', 'MetaTitle', 'MetaDescription', 'OgTitle', 'OgDescription', 'OgImageId', 'TwitterCard', 'Canonical', 'Noindex', 'Nofollow', 'TranslatedFields'])
            ->find()
            ->toArray();

        $texts = [];

        foreach ($rows as $row) {
            $locale = (string) $row['Locale'];
            $texts[(int) $row['Id']][$locale] = new StoredPageTexts(
                $locale,
                self::text($row['Title']),
                self::text($row['Slug']),
                self::text($row['FixedUrl']),
                self::text($row['Chapo']),
                self::text($row['Description']),
                self::text($row['MetaTitle']),
                self::text($row['MetaDescription']),
                self::text($row['OgTitle']),
                self::text($row['OgDescription']),
                self::number($row['OgImageId']),
                self::text($row['TwitterCard']),
                self::text($row['Canonical']),
                (int) $row['Noindex'],
                (int) $row['Nofollow'],
                self::text($row['TranslatedFields']),
            );
        }

        return $texts;
    }

    public function inTreeOrder(): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = CmsPageQuery::create()
            ->filterByDeletedAt(null, Criteria::ISNULL)
            ->orderByParent()
            ->orderByPosition()
            ->orderById()
            ->select(self::PAGE_COLUMNS)
            ->find()
            ->toArray();

        return array_map($this->page(...), $rows);
    }

    public function showing(array $imageIds): array
    {
        $imageIds = array_values(array_unique($imageIds));

        if ([] === $imageIds) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = CmsPageQuery::create()
            ->filterByDeletedAt(null, Criteria::ISNULL)
            ->filterByImageId($imageIds, Criteria::IN)
            ->orderById()
            ->select(['Id', 'ImageId'])
            ->find()
            ->toArray();

        $pages = [];

        foreach ($rows as $row) {
            $pages[(int) $row['Id']] = (int) $row['ImageId'];
        }

        return $pages;
    }

    public function modelsOf(string $pageType): array
    {
        $ids = CmsPageQuery::create()->filterByPageType($pageType)->filterByModel(1)->orderById()->select(['Id'])->find()->toArray();

        return array_map(intval(...), $ids);
    }

    public function idsOutOfTheBin(array $only = [], ?int $model = null, ?int $exceptModel = null): array
    {
        $query = CmsPageQuery::create()->filterByDeletedAt(null, Criteria::ISNULL)->orderById();

        if ([] !== $only) {
            $query->filterById($only, Criteria::IN);
        }

        if (null !== $model) {
            $query->filterByModel($model);
        }

        if (null !== $exceptModel) {
            $query->filterByModel($exceptModel, Criteria::NOT_EQUAL);
        }

        return array_map(intval(...), $query->select(['Id'])->find()->toArray());
    }

    public function ofKind(string $kind, bool $inBin = false): array
    {
        $query = CmsPageQuery::create()
            ->filterByModel(2)
            ->filterByContentKind($kind)
            ->filterByDeletedAt(null, $inBin ? Criteria::ISNOTNULL : Criteria::ISNULL);
        $query = $inBin ? $query->orderByDeletedAt(Criteria::DESC)->orderById(Criteria::DESC) : $query->orderById();

        /** @var list<array<string, mixed>> $rows */
        $rows = $query->select(self::PAGE_COLUMNS)->find()->toArray();

        return array_map($this->page(...), $rows);
    }

    public function create(NewPage $page): int
    {
        $now = StoredTime::now();
        $this->run(
            'INSERT INTO cms_page (parent, position, visible, page_type, model, content_kind, title_band, fields, image_id, tag_id, publish_at, unpublish_at, created_by, updated_by, created_at, updated_at)'
            .' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $page->parent, $page->position, $page->visible, $page->pageType, $page->model, self::encoded($page->contentKind), $page->titleBand,
                self::encoded($page->fields), $page->imageId, $page->tagId, self::stored($page->publishAt), self::stored($page->unpublishAt),
                $page->createdBy, $page->createdBy, $now, $now,
            ],
        );

        return (int) Propel::getConnection('TheliaMain')->lastInsertId();
    }

    public function saveSettings(int $id, PageSettings $settings): void
    {
        $this->run(
            'UPDATE cms_page SET parent = ?, page_type = ?, visible = ?, title_band = ?, fields = ?, image_id = ?, tag_id = ?, publish_at = ?, unpublish_at = ?, updated_by = ?, updated_at = ? WHERE id = ?',
            [
                $settings->parent, $settings->pageType, $settings->visible, $settings->titleBand, self::encoded($settings->fields), $settings->imageId,
                $settings->tagId, self::stored($settings->publishAt), self::stored($settings->unpublishAt), $settings->changedBy, StoredTime::now(), $id,
            ],
        );
    }

    public function overwrite(int $id, NewPage $values, ?int $changedBy): void
    {
        $this->run(
            'UPDATE cms_page SET parent = ?, position = ?, visible = ?, page_type = ?, model = ?, content_kind = ?, title_band = ?, fields = ?, image_id = ?, tag_id = ?,'
            .' publish_at = ?, unpublish_at = ?, updated_by = ?, updated_at = ? WHERE id = ?',
            [
                $values->parent, $values->position, $values->visible, $values->pageType, $values->model, self::encoded($values->contentKind), $values->titleBand,
                self::encoded($values->fields), $values->imageId, $values->tagId, self::stored($values->publishAt), self::stored($values->unpublishAt),
                $changedBy, StoredTime::now(), $id,
            ],
        );
    }

    public function writeFields(int $id, ?string $fields, ?int $changedBy): void
    {
        $this->run('UPDATE cms_page SET fields = ?, updated_by = ?, updated_at = ? WHERE id = ?', [self::encoded($fields), $changedBy, StoredTime::now(), $id]);
    }

    public function writeTexts(int $id, StoredPageTexts $texts, ?int $changedBy): void
    {
        $this->run(
            'INSERT INTO cms_page_i18n (id, locale, title, slug, fixed_url, chapo, description, meta_title, meta_description, og_title, og_description, og_image_id, twitter_card, canonical, noindex, nofollow, translated_fields)'
            .' SELECT id, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? FROM cms_page WHERE id = ?'
            .' ON DUPLICATE KEY UPDATE title = VALUES(title), slug = VALUES(slug), fixed_url = VALUES(fixed_url), chapo = VALUES(chapo), description = VALUES(description),'
            .' meta_title = VALUES(meta_title), meta_description = VALUES(meta_description), og_title = VALUES(og_title), og_description = VALUES(og_description),'
            .' og_image_id = VALUES(og_image_id), twitter_card = VALUES(twitter_card), canonical = VALUES(canonical), noindex = VALUES(noindex),'
            .' nofollow = VALUES(nofollow), translated_fields = VALUES(translated_fields)',
            [
                $texts->locale, self::encoded($texts->title), self::encoded($texts->slug), self::encoded($texts->fixedUrl), self::encoded($texts->chapo),
                self::encoded($texts->description), self::encoded($texts->metaTitle), self::encoded($texts->metaDescription), self::encoded($texts->ogTitle),
                self::encoded($texts->ogDescription), $texts->ogImageId, self::encoded($texts->twitterCard), self::encoded($texts->canonical),
                $texts->noindex, $texts->nofollow, self::encoded($texts->translatedFields), $id,
            ],
        );
        $this->run('UPDATE cms_page SET updated_by = ?, updated_at = ? WHERE id = ?', [$changedBy, StoredTime::now(), $id]);
    }

    public function writeSlug(int $id, string $locale, string $slug): void
    {
        $this->run(
            'INSERT INTO cms_page_i18n (id, locale, slug) SELECT id, ?, ? FROM cms_page WHERE id = ? ON DUPLICATE KEY UPDATE slug = VALUES(slug)',
            [$locale, self::encoded($slug), $id],
        );
    }

    public function arrange(array $places, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($places as $place) {
            $this->run('UPDATE cms_page SET parent = ?, position = ?, updated_by = ?, updated_at = ? WHERE id = ?', [$place->parent, $place->position, $changedBy, $now, $place->pageId]);
        }
    }

    public function setVisibility(array $ids, bool $visible, ?int $changedBy): void
    {
        $this->ofPages('UPDATE cms_page SET visible = ?, updated_by = ?, updated_at = ?', [$visible ? 1 : 0, $changedBy, StoredTime::now()], $ids);
    }

    public function setTag(array $ids, ?int $tagId, ?int $changedBy): void
    {
        $this->ofPages('UPDATE cms_page SET tag_id = ?, updated_by = ?, updated_at = ?', [$tagId, $changedBy, StoredTime::now()], $ids);
    }

    public function moveToBin(array $ids, ?int $changedBy): void
    {
        $now = StoredTime::now();
        $this->ofPages('UPDATE cms_page SET deleted_at = ?, updated_by = ?, updated_at = ?', [$now, $changedBy, $now], $ids);
    }

    public function restore(array $ids, ?int $changedBy): void
    {
        $this->ofPages('UPDATE cms_page SET deleted_at = NULL, updated_by = ?, updated_at = ?', [$changedBy, StoredTime::now()], $ids);
    }

    public function purge(array $ids): void
    {
        $this->ofPages('DELETE FROM cms_page', [], $ids);
    }

    public function signAs(array $ids, ?int $changedBy): void
    {
        $this->ofPages('UPDATE cms_page SET updated_by = ?', [$changedBy], $ids);
    }

    /**
     * @param list<int|string|null> $bindings
     * @param list<int>             $ids
     */
    private function ofPages(string $statement, array $bindings, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this->run($statement.' WHERE id IN ('.implode(',', array_map(intval(...), $ids)).')', $bindings);
    }

    /**
     * @param list<int|string|null> $bindings
     */
    private function run(string $statement, array $bindings): void
    {
        Propel::getConnection('TheliaMain')->prepare($statement)->execute($bindings);

        // What a model read before holds the values of before; the next read goes to the table.
        CmsPageTableMap::clearInstancePool();
        CmsPageI18nTableMap::clearInstancePool();
    }

    private static function encoded(?string $value): ?string
    {
        return SupplementaryCharacters::toNumericReferences($value);
    }

    private static function stored(?\DateTimeInterface $date): ?string
    {
        return null === $date ? null : StoredTime::of($date);
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : SupplementaryCharacters::fromNumericReferences((string) $value);
    }

    private static function number(mixed $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}
