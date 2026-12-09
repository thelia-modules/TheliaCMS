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

namespace TheliaCMS\Partial\Admin;

use OpenStudio\CmsBundle\Partial\Admin\SourceAnswers;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use TheliaCMS\Partial\Catalogue\PickableCategories;
use TheliaCMS\Partial\Catalogue\PickableContents;
use TheliaCMS\Partial\Catalogue\PickableFolders;
use TheliaCMS\Partial\Catalogue\PickableProducts;

/**
 * The searched sources of the "Product" and "Category" blocks and of the target
 * of a menu entry, too long to list at once, answered as `SourceAnswers` does
 * (`?q=` the items matching the text an editor typed, `?id=` the item already
 * chosen, online or not). The pages have their own source, in the core
 * (`PageSourceController`).
 *
 * A block shows what it points at, so its products and categories are the
 * online ones; a menu may be prepared before its target goes online, so it
 * asks the offline ones too (`?offline=1`), named as such.
 *
 * Under `/admin/cms`, so the guard of the module checks the administrator.
 */
final readonly class CatalogueSourceController
{
    public function __construct(
        private PickableProducts $products,
        private PickableCategories $categories,
        private PickableContents $contents,
        private PickableFolders $folders,
        private SourceAnswers $answers,
    ) {
    }

    #[Route('/admin/cms/partials/sources/products', name: 'admin.cms.partials.sources.products', methods: ['GET'])]
    public function products(Request $request): Response
    {
        $withOffline = $request->query->getBoolean('offline');

        return $this->answers->answer(
            $request,
            $this->products->find(...),
            fn (string $text, string $locale): array => $this->products->search($text, $locale, $withOffline),
            fn (string $text, string $locale): int => $this->products->total($text, $locale, $withOffline),
        );
    }

    #[Route('/admin/cms/partials/sources/categories', name: 'admin.cms.partials.sources.categories', methods: ['GET'])]
    public function categories(Request $request): Response
    {
        $withOffline = $request->query->getBoolean('offline');

        return $this->answers->answer(
            $request,
            $this->categories->find(...),
            fn (string $text, string $locale): array => $this->categories->search($text, $locale, $withOffline),
            fn (string $text, string $locale): int => $this->categories->total($text, $locale, $withOffline),
        );
    }

    /** The contents of the shop, online or not, which a menu may point at. */
    #[Route('/admin/cms/partials/sources/contents', name: 'admin.cms.partials.sources.contents', methods: ['GET'])]
    public function contents(Request $request): Response
    {
        return $this->answers->answer($request, $this->contents->find(...), $this->contents->search(...), $this->contents->total(...));
    }

    /**
     * The folders of the shop, online or not, searched: beside the list of the
     * online ones a block of the theme reads whole.
     */
    #[Route('/admin/cms/partials/sources/folders/search', name: 'admin.cms.partials.sources.folders.search', methods: ['GET'])]
    public function folders(Request $request): Response
    {
        return $this->answers->answer($request, $this->folders->find(...), $this->folders->search(...), $this->folders->total(...));
    }

    /**
     * Folders an editor may pick for a component of the theme: the online ones, whole.
     */
    #[Route('/admin/cms/partials/sources/folders', name: 'admin.cms.partials.sources.folders', methods: ['GET'])]
    public function visibleFolders(Request $request): Response
    {
        $locale = $request->getLocale();

        return new JsonResponse(array_map(
            static function ($folder) use ($locale): array {
                $folder->setLocale($locale);

                return ['id' => (int) $folder->getId(), 'name' => (string) $folder->getTitle()];
            },
            $this->folders->visible(),
        ));
    }
}
