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

namespace TheliaCMS\Generation\Admin;

use OpenStudio\CmsBundle\Catalogue\Admin\ItemContentStatus;
use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\ItemFieldValues;
use OpenStudio\CmsBundle\Catalogue\ItemTemplates;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentTarget;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Content\Editing\TranslationLink;
use OpenStudio\CmsBundle\Content\Editing\TranslationSource;
use OpenStudio\CmsBundle\Generation\Admin\ContentFields;
use OpenStudio\CmsBundle\Generation\Admin\ContentSubject;
use OpenStudio\CmsBundle\Generation\Admin\FieldsScreenTarget;
use OpenStudio\CmsBundle\Generation\Admin\TemplateChoice;
use OpenStudio\CmsBundle\Generation\Admin\TranslationSources;
use OpenStudio\CmsBundle\Generation\Alongside;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\PageTypeDetails;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Model\Lang;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Catalogue\Admin\EmptyItemContentException;
use TheliaCMS\Catalogue\Admin\ItemAccessibilityException;
use TheliaCMS\Catalogue\Admin\ItemHeadingStructureException;
use TheliaCMS\Catalogue\DealerStores;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Page\Admin\EditLanguage;
use TheliaCMS\Preview\ItemPreviewLink;

/**
 * A catalogue item on the content screen: the fields of the page template it
 * follows, no component to make, no proposal for search engines; the screen of
 * the item in the back office of the shop is its way back.
 */
final readonly class ItemScreenTarget implements FieldsScreenTarget
{
    private const array ROUTES = [
        'generate' => 'admin.cms.catalogue.content.generate',
        'revise' => 'admin.cms.catalogue.content.revise',
        'section' => 'admin.cms.catalogue.content.section',
        'update' => 'admin.cms.catalogue.content.update',
        'remove' => 'admin.cms.catalogue.content.remove',
        'restore' => 'admin.cms.catalogue.content.restore',
        'move' => 'admin.cms.catalogue.content.move',
        'duplicate' => 'admin.cms.catalogue.content.duplicate',
        'add' => 'admin.cms.catalogue.content.add',
        'translate' => 'admin.cms.catalogue.content.translate',
        'translation' => 'admin.cms.catalogue.content.translation',
        'publish' => 'admin.cms.catalogue.content.publish',
        'undo' => 'admin.cms.catalogue.content.undo',
        'redo' => 'admin.cms.catalogue.content.redo',
        'fields' => 'admin.cms.catalogue.content.fields',
        'template' => 'admin.cms.catalogue.content.template',
        'model' => 'admin.cms.catalogue.content.model',
    ];

    public function __construct(
        private CatalogueItem $item,
        private Lang $lang,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private ItemContentRepository $contents,
        private ContentWriter $writer,
        private ContentTargets $contentTargets,
        private GenerationTargets $generationTargets,
        private ItemPreviewLink $previewLinks,
        private TranslationSources $translationSources,
        private TranslationFreshness $freshness,
        private ItemTemplates $templates,
        private ItemFields $fields,
    ) {
    }

    public function language(): Language
    {
        return TheliaLanguages::from($this->lang);
    }

    public function locale(): string
    {
        return $this->item->locale;
    }

    public function screenUrl(): string
    {
        return $this->urls->generate('admin.cms.catalogue.content.edit', $this->parameters());
    }

    public function subject(): ContentSubject
    {
        $item = $this->item;
        $fields = $this->fields->of($item->type, $item->id, $item->locale);
        $status = ItemContentStatus::resolve($this->contents->find($item->type, $item->id, $item->locale), $fields);
        $parameters = $this->parameters();
        $routes = ['screen' => $this->screenUrl()];

        foreach (self::ROUTES as $action => $name) {
            $routes[$action] = $this->urls->generate($name, $parameters);
        }

        $row = $this->contentTarget()->row();
        $template = $this->templates->of($item->type, $item->id);

        return new ContentSubject(
            target: $this->generationTarget(),
            locale: $item->locale,
            statusLabel: $status->label(),
            statusBadgeClass: $status->badgeClass(),
            backUrl: $this->editUrl(),
            backLabel: $this->support->translate($item->type->backLabel()),
            draftPreviewUrl: $this->previewLinks->urlFor($item->type, $item->id, $item->locale),
            previewUrl: $item->url,
            document: $this->draftDocument(),
            publishHint: $this->support->translate('Publishing puts the draft online on the page of the item, under what the theme shows of it.'),
            routes: $routes,
            testId: 'cms-item-content',
            translationSources: $this->translationSources(),
            draftPagePreviewUrl: $this->previewLinks->pageUrlFor($item),
            template: null === $template ? null : [
                'label' => $template->title($item->locale),
                'url' => $this->urls->generate('admin.cms.settings.page_types.edit', ['code' => $template->code]),
            ],
            previousDrafts: $this->writer->previousDrafts($this->contentTarget()),
            translationLink: $this->translationLink(),
            draftVersion: $row->draftVersion(),
            draftAuthor: $row->draftAuthor(),
            draftChangedAt: $row->updatedAt(),
            fields: self::contentFields($fields),
            templateChoice: $this->templateChoice($template),
        );
    }

    public function contentTarget(): ContentTarget
    {
        return $this->contentTargets->forItem($this->item);
    }

    public function generationTarget(): GenerationTarget
    {
        return $this->generationTargets->forItem($this->item);
    }

    public function draftDocument(): ?Document
    {
        return $this->contents->draftDocument($this->item->type, $this->item->id, $this->item->locale);
    }

    public function draftHtml(): ?string
    {
        return $this->contents->find($this->item->type, $this->item->id, $this->item->locale)?->draftHtml;
    }

    public function translationSources(): array
    {
        return $this->translationSources->forItem($this->item->type, $this->item->id, $this->item->locale);
    }

    public function translationSource(string $sourceLocale): ?TranslationSource
    {
        return $this->translationSources->itemSource($this->item->type, $this->item->id, $sourceLocale);
    }

    public function translationLink(): ?TranslationLink
    {
        $item = $this->item;

        return $this->freshness->link($this->contentTarget(), fn (string $locale): ContentTarget => $this->contentTargets->forItemKey($item->type, $item->id, $locale));
    }

    public function followTranslation(string $sourceLocale): bool
    {
        $item = $this->item;

        return $this->freshness->follow($this->contentTarget(), $this->contentTargets->forItemKey($item->type, $item->id, $sourceLocale));
    }

    public function recordTranslation(string $sourceLocale, TranslationSource $source): void
    {
        $this->freshness->record($this->contentTarget(), $sourceLocale, $source);
    }

    public function prepare(GenerationRequest $generation): GenerationRequest
    {
        return $generation;
    }

    /** The header of an item is the core's: a translation does not read it. */
    public function translationHeader(string $sourceLocale): ?PageHeader
    {
        return null;
    }

    /** The header of an item is the core's: of what the answer writes besides the document, only the fields are saved. */
    public function saveAlongside(Alongside $alongside): ?HeaderOutcome
    {
        if (null !== $alongside->fields && [] !== $alongside->fields) {
            $this->saveFields($alongside->fields);
        }

        return null;
    }

    /** Saved in the draft: they go online with the next publication. */
    public function saveFields(array $values): void
    {
        $this->fields->saveDraft($this->item->type, $this->item->id, $this->item->locale, $values);
    }

    public function nothingToChange(): string
    {
        return $this->support->translate('This content holds nothing to change yet: write it from a brief first.');
    }

    public function invalidWhenPublishing(): string
    {
        return $this->support->translate('The content was not published: it is no longer valid. Open it in the editor to see what to fix.');
    }

    public function online(): string
    {
        return $this->support->translate('The content is online on the page of the item.');
    }

    public function explainRefusal(\Throwable $refusal): ?array
    {
        return match (true) {
            $refusal instanceof ItemHeadingStructureException => [...$refusal->problems, $this->support->translate('The content was not published: fix the heading structure first.')],
            $refusal instanceof ItemAccessibilityException => [...$refusal->problems, $this->support->translate('The content was not published: fix the accessibility problems first.')],
            $refusal instanceof EmptyItemContentException => [$this->support->translate('This content is empty: write it before publishing it.')],
            $refusal instanceof MissingPageFieldsException => [$this->support->translate('Fill in the fields this type requires before publishing: %fields%.', ['%fields%' => implode(', ', $refusal->labels)])],
            default => null,
        };
    }

    private static function contentFields(ItemFieldValues $values): ?ContentFields
    {
        return $values->definitions->isEmpty() ? null : new ContentFields($values->definitions, $values->draft, waitForPublication: true);
    }

    private function templateChoice(?PageTypeDetails $followed): ?TemplateChoice
    {
        $item = $this->item;
        $offered = array_map(static fn (PageTypeDetails $details): string => $details->title($item->locale), $this->templates->offeredTo($item->type, $item->id));

        if ([] === $offered) {
            return null;
        }

        return null === $followed ? new TemplateChoice($offered) : new TemplateChoice(
            $offered,
            $followed->code,
            $this->templates->hasModel($followed),
            null !== $this->templates->modelDraft($followed, $item->locale),
        );
    }

    /**
     * @return array<string, int|string|null>
     */
    private function parameters(): array
    {
        return ['type' => $this->item->type->value, 'id' => $this->item->id, EditLanguage::PARAMETER => $this->lang->getId()];
    }

    /**
     * The edit screen of the item in the back office of the shop, in the
     * language being edited.
     */
    private function editUrl(): string
    {
        $item = $this->item;
        $language = [EditLanguage::PARAMETER => $this->lang->getId()];

        return match ($item->type) {
            CatalogueItemType::Product => $this->urls->generate('admin.products.update', ['product_id' => $item->id] + $language),
            CatalogueItemType::Category => $this->urls->generate('admin.categories.update', ['category_id' => $item->id] + $language),
            CatalogueItemType::Content => $this->urls->generate('admin.content.update', ['content_id' => $item->id] + $language),
            CatalogueItemType::Folder => $this->urls->generate('admin.folders.update', ['folder_id' => $item->id] + $language),
            CatalogueItemType::Dealer => DealerStores::editUrl($this->urls, $item->id, $language),
        };
    }
}
