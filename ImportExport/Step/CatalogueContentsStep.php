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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\Storage\ImportedItemContent;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Generation\ProvenanceNormalizer;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\Step\ImportedContent;
use OpenStudio\CmsBundle\ImportExport\Step\ImportedDate;
use OpenStudio\CmsBundle\Page\PageTypeCode;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use Propel\Runtime\Connection\ConnectionInterface;
use Symfony\Component\Clock\Clock;
use TheliaCMS\Catalogue\CatalogueItemKeys;

/**
 * The documents of the catalogue items, each put on the item its key names here.
 */
final readonly class CatalogueContentsStep
{
    public function __construct(
        private ImportedContent $content,
        private ItemContentRows $itemContents,
        private ItemTemplateRows $itemTemplates,
        private PageTypeRepository $pageTypes,
        private CatalogueItemKeys $itemKeys = new CatalogueItemKeys(),
    ) {
    }

    /**
     * The documents of the catalogue items, each put on the item its key names
     * here. An item this site does not have is said, not created: the module
     * writes no product, category, content or folder.
     *
     * @param array<int, int> $mediaMap
     */
    public function import(SiteDocument $document, ImportOptions $options, ImportReport $report, array $mediaMap, ConnectionInterface $connection): void
    {
        foreach ($document->catalogueContents() as $entry) {
            $type = CatalogueItemType::tryFrom((string) ($entry['type'] ?? ''));
            $key = \is_array($entry['key'] ?? null) ? $entry['key'] : [];
            $id = null === $type ? null : $this->itemKeys->find($type, $key);

            if (null === $type || null === $id) {
                $report->warn(\sprintf(
                    'The CMS content of the %s %s was left out: this site has no such item.',
                    (string) ($entry['type'] ?? '?'),
                    self::describeKey($key),
                ));
                $report->skipped('catalogue contents');

                continue;
            }

            $this->importTemplate($entry['template'] ?? null, $entry['fields'] ?? null, $type, $id, $key, $options, $report);

            // An item that only follows a template has nothing more to bring.
            if ([] === ($entry['contents'] ?? null) && null !== ($entry['template'] ?? null)) {
                continue;
            }

            $existing = $this->itemContents->held($type->value, $id);

            if ($existing && !$options->replace) {
                $report->skipped('catalogue contents');

                continue;
            }

            foreach (\is_array($entry['contents'] ?? null) ? $entry['contents'] : [] as $locale => $content) {
                if (!\is_array($content)) {
                    continue;
                }

                $locale = (string) $locale;
                $where = \sprintf('the CMS content of the %s %s in %s', $type->value, self::describeKey($key), $locale);
                $draftDocument = $this->content->document($content['draft_document'] ?? null, $mediaMap, $report, 'The draft of '.$where);
                $draftHtml = $this->content->html($content['draft_html'] ?? null, $mediaMap, $options, $report, 'The draft of '.$where);
                $publishedDocument = $this->content->document($content['published_document'] ?? null, $mediaMap, $report, 'The published version of '.$where);
                $publishedHtml = $this->content->html($content['published_html'] ?? null, $mediaMap, $options, $report, 'The published version of '.$where);
                $publishedAt = ImportedDate::parse($content['published_at'] ?? null);

                // A draft replaced moves its version (the storage does it): a screen open on the one it
                // replaces is refused rather than writing over the import. The date of the last update is
                // kept as for a page, or every imported document would read "modified since publication".
                $this->itemContents->overwrite(new ContentKey($type->value, $id, $locale), new ImportedItemContent(
                    $draftDocument,
                    $draftHtml,
                    ProvenanceNormalizer::normalize($content['draft_provenance'] ?? null),
                    $publishedDocument,
                    $publishedHtml,
                    ProvenanceNormalizer::normalize($content['published_provenance'] ?? null),
                    $publishedAt,
                    ImportedDate::parse($content['updated_at'] ?? null) ?? $publishedAt ?? Clock::get()->now(),
                ));
            }

            $existing ? $report->replaced('catalogue contents') : $report->created('catalogue contents');
        }
    }

    /**
     * The template the item follows. The one it has here is replaced as its document is, when the import replaces; a
     * template this site does not have is said, not created: a code alone would follow nothing. The values of its fields
     * come with it; a file that says nothing of them, written before they existed, leaves the ones of the item.
     *
     * @param array<string, mixed> $key
     */
    private function importTemplate(mixed $template, mixed $fields, CatalogueItemType $type, int $id, array $key, ImportOptions $options, ImportReport $report): void
    {
        if (null === $template) {
            return;
        }

        if (!\is_string($template) || PageTypeCode::DEFAULT === $template || !$this->pageTypes->exists($template)) {
            $report->warn(\sprintf(
                'The page template "%s" of the %s %s was left out: this site has no such template.',
                \is_string($template) ? $template : '?',
                $type->value,
                self::describeKey($key),
            ));
            $report->skipped('catalogue templates');

            return;
        }

        $current = $this->itemTemplates->pageTypeOf($type->value, $id);

        if (null !== $current && !$options->replace) {
            $report->skipped('catalogue templates');

            return;
        }

        $this->itemTemplates->assign($type->value, $id, $template);

        if (\is_array($fields)) {
            $this->importFields($fields, $type, $id);
        }

        null === $current ? $report->created('catalogue templates') : $report->replaced('catalogue templates');
    }

    /**
     * @param array<mixed> $fields the values shared by the languages, and the ones of each under `translations`
     */
    private function importFields(array $fields, CatalogueItemType $type, int $id): void
    {
        $draft = ImportedFields::json($fields['draft'] ?? null);
        $published = ImportedFields::json($fields['published'] ?? null);
        // No language: the shared values alone, for an item that has no other.
        $this->itemTemplates->overwriteFields($type->value, $id, '', new StoredItemFields($draft, null, $published));

        foreach (\is_array($fields['translations'] ?? null) ? $fields['translations'] : [] as $locale => $values) {
            if (\is_array($values)) {
                $this->itemTemplates->overwriteFields($type->value, $id, (string) $locale, new StoredItemFields(
                    $draft,
                    ImportedFields::json($values['draft'] ?? null),
                    $published,
                    ImportedFields::json($values['published'] ?? null),
                ));
            }
        }
    }

    /**
     * @param array<string, mixed> $key
     */
    private static function describeKey(array $key): string
    {
        if (\is_string($key['reference'] ?? null) && '' !== $key['reference']) {
            return \sprintf('with the reference "%s"', $key['reference']);
        }

        $urls = \is_array($key['urls'] ?? null) ? array_filter($key['urls'], 'is_string') : [];

        return [] === $urls ? 'with no reference nor address' : \sprintf('at "%s"', reset($urls));
    }
}
