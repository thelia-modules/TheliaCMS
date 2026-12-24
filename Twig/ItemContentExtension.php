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

namespace TheliaCMS\Twig;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Field\FieldFormatter;
use OpenStudio\CmsBundle\Partial\PartialRenderer;
use Thelia\Domain\Ai\Twig\AiTransparencyExtension;
use TheliaCMS\Catalogue\PrintedDocuments;
use TheliaCMS\Preview\ItemDraftRequest;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The document of a catalogue item, where the theme prints it:
 * `{{ cms_item_content('product', product.id) }}`.
 *
 * Markup, unlike the rest of the template API: the document is markup, the
 * one the editor wrote and the publication filtered. Its live content (a
 * form, a menu) is drawn when the page is served, as on a page of the CMS.
 */
final class ItemContentExtension extends AbstractExtension
{
    public function __construct(
        private readonly ItemContentRepository $contents,
        private readonly PartialRenderer $partials,
        private readonly Languages $languages,
        private readonly ItemDraftRequest $draftRequest,
        private readonly AiTransparencyExtension $transparency,
        private readonly PrintedDocuments $printed,
        private readonly ItemFields $fields,
        private readonly FieldFormatter $fieldFormatter,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('cms_item_content', $this->itemContent(...), ['is_safe' => ['html']]),
            new TwigFunction('cms_item_fields', $this->itemFields(...)),
        ];
    }

    /**
     * The published document of the item in the language being served, or
     * an empty string: an unknown type, an item without a document, or one
     * whose document is offline all print nothing, so a theme calls it
     * without testing first.
     *
     * The page opened from the signed link to the draft of this item, in
     * this language, prints the draft instead: the editor reads it in the
     * page it will go online on.
     */
    public function itemContent(string $type, int|string|null $id, ?string $locale = null): string
    {
        $itemType = CatalogueItemType::tryFrom($type);
        $itemId = (int) $id;

        if (null === $itemType || $itemId <= 0) {
            return '';
        }

        $locale ??= $this->languages->visitor()->locale;
        $draft = $this->draftRequest->opensDraftOf($itemType, $itemId, $locale);
        $content = $this->contents->find($itemType, $itemId, $locale);
        $html = $draft ? $content?->draftHtml : $this->contents->publishedHtml($itemType, $itemId, $locale);

        if (null === $html) {
            return '';
        }

        if (!$draft) {
            $this->printed->record($itemType, $itemId);
        }

        $html = (string) $this->partials->substitute($html, $locale);

        // A document the model wrote carries the mark of the core (AI Act,
        // article 50(2)) on an element of its own: the theme prints markup
        // it does not know, so the element is added here, and only for a
        // marked document. The mark is stored apart from the HTML, whose
        // sanitizer removes every `data-*` attribute it does not know.
        $attributes = $this->transparency->provenanceAttributes($draft ? $content?->draftProvenance : $content?->publishedProvenance);

        return '' === $attributes ? $html : '<div class="cms-item-content" '.$attributes.'>'.$html.'</div>';
    }

    /**
     * The fields of the page template of the item that hold a value, as
     * `cms_page_fields()` gives the ones of a page: the values that went
     * online with the last publication, none while the content of the item is
     * offline in this language, and the ones of the draft on the page opened
     * from the signed link to it. Data, escaped by the template.
     *
     * @return list<array{code: string, label: string, value: int|float|string|bool, text: string}>
     */
    public function itemFields(string $type, int|string|null $id, ?string $locale = null): array
    {
        $itemType = CatalogueItemType::tryFrom($type);
        $itemId = (int) $id;

        if (null === $itemType || $itemId <= 0) {
            return [];
        }

        $locale ??= $this->languages->visitor()->locale;
        $values = $this->fields->of($itemType, $itemId, $locale);

        if ($values->definitions->isEmpty()) {
            return [];
        }

        return $this->fieldFormatter->rows(
            $values->definitions,
            $this->draftRequest->opensDraftOf($itemType, $itemId, $locale) ? $values->draft : $this->fields->online($itemType, $itemId, $locale),
            $locale,
        );
    }
}
