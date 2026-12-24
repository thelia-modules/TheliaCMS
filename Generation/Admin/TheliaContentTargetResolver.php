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

use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\ItemTemplates;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Generation\Admin\ContentScreenTarget;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use OpenStudio\CmsBundle\Generation\Admin\PageTargetResolver;
use OpenStudio\CmsBundle\Generation\Admin\TranslationSources;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Catalogue\CatalogueItems;
use TheliaCMS\Page\Admin\EditLanguage;
use TheliaCMS\Preview\ItemPreviewLink;

/**
 * The content screen of the shop: a page, read by the core (`PageTargetResolver`), or a catalogue item by its type
 * and id, 404 when there is none. The language of an item is resolved before the item: its texts are read in it.
 */
final readonly class TheliaContentTargetResolver implements ContentTargetResolver
{
    public function __construct(
        private PageTargetResolver $pages,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private EditLanguage $languages,
        private CatalogueItems $items,
        private ItemContentRepository $itemContents,
        private ContentWriter $writer,
        private ContentTargets $contentTargets,
        private GenerationTargets $generationTargets,
        private ItemPreviewLink $itemPreviewLinks,
        private TranslationSources $translationSources,
        private TranslationFreshness $freshness,
        private ItemTemplates $templates,
        private ItemFields $fields,
    ) {
    }

    public function resolve(Request $request, int $id, ?string $type = null): ContentScreenTarget
    {
        return null === $type ? $this->pages->page($request, $id) : $this->item($request, CatalogueItemType::from($type), $id);
    }

    /**
     * The item is looked up after the language: its texts are read in it.
     */
    private function item(Request $request, CatalogueItemType $type, int $id): ItemScreenTarget
    {
        $lang = $this->languages->resolve($request);
        $item = $this->items->find($type, $id, (string) $lang->getLocale());

        if (!$item instanceof CatalogueItem) {
            throw new NotFoundHttpException();
        }

        return new ItemScreenTarget(
            $item,
            $lang,
            $this->urls,
            $this->support,
            $this->itemContents,
            $this->writer,
            $this->contentTargets,
            $this->generationTargets,
            $this->itemPreviewLinks,
            $this->translationSources,
            $this->freshness,
            $this->templates,
            $this->fields,
        );
    }
}
