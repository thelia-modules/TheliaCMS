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

namespace TheliaCMS\ImportExport\Step;

use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\Pipeline\PublishedContentSanitizer;
use OpenStudio\CmsBundle\Generation\ProvenanceNormalizer;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\Step\ImportedContent;
use OpenStudio\CmsBundle\ImportExport\Step\ImportedDate;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\ImportedPageContent;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Search\SearchTextExtractor;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Propel\Runtime\Connection\ConnectionInterface;
use Symfony\Component\Clock\Clock;

/**
 * The pages of a file, with their content in every language and their search entry.
 */
final readonly class PagesStep
{
    public function __construct(
        private PageTypeRepository $pageTypes,
        private PageAddresses $addresses,
        private PageTaxonomy $taxonomy,
        private ImportedContent $content,
        private SearchTextExtractor $searchText,
        private PublishedContentSanitizer $sanitizer,
        private HeaderZone $zones,
        private ContentKinds $kinds,
        private PageAuthorship $authorship,
        private PageRows $pages,
        private PageContentRows $contents,
        private PageSearchRows $search,
    ) {
    }

    /**
     * @param array<int, int> $mediaMap
     *
     * @return array<string, int> page id here, by uid in the file
     */
    public function import(
        SiteDocument $document,
        ImportOptions $options,
        ImportReport $report,
        array $mediaMap,
        ConnectionInterface $connection,
    ): array {
        $pageIds = [];
        $knownTypes = $this->pageTypes->codes();
        $zoneImported = false;

        foreach ($document->pages() as $page) {
            $uid = (string) ($page['uid'] ?? '');
            $translations = $page['translations'] ?? [];

            if ([] === $translations) {
                $report->skipped('pages');

                continue;
            }

            $kindCode = self::kindOf($page);
            $isZone = HeaderZone::KIND === $kindCode;
            $isKind = null !== $kindCode && !$isZone;
            $demotedZone = false;

            // A kind no active module declares has no screen to be written on:
            // its content would sit in the database, shown nowhere.
            if ($isKind && !$this->kinds->has((string) $kindCode)) {
                $report->warn(\sprintf('Page "%s" is a content of the kind "%s", which no active module declares: it was not imported.', $uid, $kindCode));
                $report->skipped('pages');

                continue;
            }

            // The site has one zone: a second in the file comes in as an
            // ordinary draft page, as a second model does.
            if ($isZone && $zoneImported) {
                $report->warn(\sprintf('Page "%s" is a header zone, and the file holds another one: it was imported as an ordinary draft page.', $uid));
                $isZone = false;
                $demotedZone = true;
            }

            $parentUid = null === ($page['parent'] ?? null) ? null : (string) $page['parent'];
            $parentId = !$isZone && !$isKind && null !== $parentUid ? ($pageIds[$parentUid] ?? 0) : 0;

            // The zone has no address to be found by: it is the page of the
            // site that is one, whatever the file calls it. A content of
            // another kind has none either, and nothing of the site to be
            // found by: it comes in as a new one, and replaces nothing.
            $existing = $isZone ? $this->zones->find() : ($isKind ? null : $this->addresses->existing($translations, $parentId));
            $zoneImported = $zoneImported || $isZone;

            if (null !== $existing && !$options->replace) {
                $pageIds[$uid] = $existing->id;
                $report->skipped('pages');

                continue;
            }

            $isModel = !$isKind && $this->taxonomy->isModel($page, $existing?->id, $report, $connection);
            $author = $this->authorship->author();
            $modelColumn = $isModel ? 1 : ($isZone || $isKind ? ContentKinds::MODEL : 0);
            $values = new NewPage(
                parent: $parentId,
                position: $isZone || $isKind ? 0 : (int) ($page['position'] ?? 0),
                // The model of a type, a hidden content and a zone left over are
                // never online as pages, whatever the file says.
                visible: !$isModel && !$isZone && !$isKind && !$demotedZone && ($page['visible'] ?? true) ? 1 : 0,
                pageType: $this->taxonomy->pageTypeOf($page, $report, $connection, $knownTypes),
                model: $modelColumn,
                contentKind: $isZone || $isKind ? $kindCode : null,
                // A file written before the setting existed keeps what the page has, or the band.
                titleBand: \array_key_exists('title_band', $page) ? (($page['title_band'] ?? true) ? 1 : 0) : ($existing->titleBand ?? 1),
                fields: self::fieldsJson($page['fields'] ?? null),
                imageId: $this->mappedImage($page['image_id'] ?? null, $mediaMap),
                tagId: $this->taxonomy->tagIdOf($page, $report, $connection),
                publishAt: ImportedDate::parse($page['publish_at'] ?? null),
                unpublishAt: ImportedDate::parse($page['unpublish_at'] ?? null),
                createdBy: $author,
            );

            // Imported by whoever runs the import, nobody from the command line. The creation, the texts and the
            // contents go through the storage on the connection of the unit the importer holds.
            if (null === $existing) {
                $id = $this->pages->create($values);
            } else {
                $id = $existing->id;
                $this->pages->overwrite($id, $values, $author);
            }

            foreach ($translations as $locale => $translation) {
                // The segment of the address is the one the table holds: the address below rewrites it.
                $this->pages->writeTexts($id, new StoredPageTexts(
                    (string) $locale,
                    (string) ($translation['title'] ?? ''),
                    $this->pages->textsIn($id, (string) $locale)->slug,
                    \is_string($translation['fixed_url'] ?? null) && '' !== trim($translation['fixed_url']) ? trim($translation['fixed_url']) : null,
                    $this->summaryHtml($translation['chapo'] ?? null, $options),
                    $this->summaryHtml($translation['description'] ?? null, $options),
                    $translation['meta_title'] ?? null,
                    $translation['meta_description'] ?? null,
                    $translation['og_title'] ?? null,
                    $translation['og_description'] ?? null,
                    $this->mappedImage($translation['og_image_id'] ?? null, $mediaMap),
                    $translation['twitter_card'] ?? null,
                    $translation['canonical'] ?? null,
                    ($translation['noindex'] ?? false) ? 1 : 0,
                    ($translation['nofollow'] ?? false) ? 1 : 0,
                    self::fieldsJson($translation['fields'] ?? null),
                ), $author);
            }

            $pageIds[$uid] = $id;

            $this->importPageContents($id, $modelColumn, $document->carriesDocuments() ? $page['contents'] ?? [] : [], $mediaMap, $options, $report, $demotedZone);

            // A hidden content has no address: it is drawn where its kind says, not served.
            foreach ($isZone || $isKind ? [] : $translations as $locale => $translation) {
                $this->addresses->refresh($id, (string) $locale, $translation['slug'] ?? null, $report);
            }

            null !== $existing ? $report->replaced('pages') : $report->created('pages');
        }

        return $pageIds;
    }

    /**
     * The kind of content a page of the file is: `kind`, or `header` for the
     * `zone: true` of a file written before the kinds, null for a page.
     *
     * @param array<string, mixed> $page
     */
    private static function kindOf(array $page): ?string
    {
        if (true === ($page['zone'] ?? false)) {
            return HeaderZone::KIND;
        }

        $kind = $page['kind'] ?? null;

        return \is_string($kind) && '' !== $kind ? $kind : null;
    }

    /**
     * Values of fields as the file carries them, stored as they are: they
     * are read through the definition of the type, which leaves out what it
     * does not take.
     */
    private static function fieldsJson(mixed $values): ?string
    {
        if (!\is_array($values) || [] === $values || array_is_list($values)) {
            return null;
        }

        return json_encode($values, \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $contents
     * @param array<int, int>      $mediaMap
     */
    private function importPageContents(int $pageId, int $pageModel, array $contents, array $mediaMap, ImportOptions $options, ImportReport $report, bool $withoutPublished = false): void
    {
        foreach ($contents as $locale => $content) {
            $locale = (string) $locale;
            $title = (string) $this->pages->textsIn($pageId, $locale)->title;
            $where = \sprintf('page "%s" in %s', $title, $locale);

            // The model of a type is never published: a version the file
            // gives it, edited by hand or written elsewhere, is left out.
            // Nor is a zone left over, imported as a draft page.
            $published = $withoutPublished || 1 === $pageModel ? [] : $content;
            $publishedHtml = $this->content->html($published['published_html'] ?? null, $mediaMap, $options, $report, 'The published version of '.$where);
            $publishedAt = ImportedDate::parse($published['published_at'] ?? null);

            // A draft replaced moves its version (the storage does it): a screen open on the one it
            // replaces is refused rather than writing over the import.
            // The back office reads "edited since it went live" from the date of the last update
            // against the publication date: it is the one the file carries, or the publication, or now,
            // else every page of a restored site asks to be published again.
            $this->contents->overwrite($pageId, $locale, new ImportedPageContent(
                $this->content->document($content['draft_document'] ?? null, $mediaMap, $report, 'The draft of '.$where),
                $this->content->html($content['draft_html'] ?? null, $mediaMap, $options, $report, 'The draft of '.$where),
                ProvenanceNormalizer::normalize($content['draft_provenance'] ?? null),
                $this->content->document($published['published_document'] ?? null, $mediaMap, $report, 'The published version of '.$where),
                $publishedHtml,
                ProvenanceNormalizer::normalize($published['published_provenance'] ?? null),
                $publishedAt,
                ImportedDate::parse($content['updated_at'] ?? null) ?? $publishedAt ?? Clock::get()->now(),
            ));

            // Without this, an imported site answers nothing at all on its own
            // search page: the index is built at publish time, and importing is
            // not publishing.
            // A hidden content is in no search: it is no page of the site.
            if (null !== $publishedAt && ContentKinds::MODEL !== $pageModel) {
                $this->search->index($pageId, $locale, trim($title.' '.$this->searchText->extract($publishedHtml)));
            }
        }
    }

    /**
     * @param array<int, int> $mediaMap
     */
    private function mappedImage(mixed $imageId, array $mediaMap): ?int
    {
        if (null === $imageId) {
            return null;
        }

        return $mediaMap[(int) $imageId] ?? null;
    }

    /**
     * The summary and the description of a page are printed by the theme as
     * they are. A file is not a trusted author either: nothing in it gets past
     * the filter an editor without the custom code right is held to, unless
     * the import is allowed custom code.
     */
    private function summaryHtml(mixed $html, ImportOptions $options): ?string
    {
        return \is_string($html) ? $this->sanitizer->html($html, $options->allowCustomCode) : null;
    }
}
