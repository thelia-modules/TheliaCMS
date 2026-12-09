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

use OpenStudio\CmsBundle\Address\Holding;
use OpenStudio\CmsBundle\Address\PageAddresses as AddressStore;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;

/**
 * Where the pages of a file are on this site already, and the address they take.
 */
final readonly class PageAddresses
{
    public function __construct(
        private CmsUrlService $urls,
        private AddressStore $addresses,
        private PageRows $pages,
        private PageAuthorship $authorship,
    ) {
    }

    /**
     * The page already published at the address this document describes, if any.
     *
     * Identity is the address rather than the title: two pages of the same site
     * may well be called "Contact", and none of them may be at the same place
     * in the tree.
     *
     * @param array<string, mixed> $translations
     */
    public function existing(array $translations, int $parentId): ?StoredPage
    {
        foreach ($translations as $locale => $translation) {
            $slug = trim((string) ($translation['slug'] ?? ''));
            $fixed = mb_strtolower(trim((string) ($translation['fixed_url'] ?? ''), ' /'), 'UTF-8');

            if ('' === $slug && '' === $fixed) {
                continue;
            }

            $url = '' !== $fixed ? $fixed : $this->addressUnder($parentId, (string) $locale, $slug);

            $holder = $this->addresses->holder($url);

            if (Holding::Page !== $holder->holding || (string) $locale !== $holder->locale) {
                continue;
            }

            // A hidden content of a kind has no address and is never the page a file is read onto.
            $page = $this->pages->find((int) $holder->pageId);

            if (null !== $page && null === $page->deletedAt && ContentKinds::MODEL !== $page->model) {
                return $page;
            }
        }

        return null;
    }

    private function addressUnder(int $parentId, string $locale, string $slug): string
    {
        if (0 === $parentId) {
            return $slug;
        }

        $parentUrl = $this->addresses->current($parentId, $locale);

        return null !== $parentUrl && '' !== $parentUrl ? $parentUrl.'/'.$slug : $slug;
    }

    public function refresh(int $pageId, string $locale, ?string $slug, ImportReport $report): void
    {
        try {
            $this->urls->refreshPage($pageId, $locale, null !== $slug && '' !== $slug ? $slug : null);
        } catch (\InvalidArgumentException $exception) {
            // A slug this site reserves — the address of its own back office,
            // for one — or a fixed address another object answers on. The page
            // is kept, under an address derived from its title, rather than the
            // whole import being refused.
            $texts = $this->pages->textsIn($pageId, $locale);
            $this->pages->writeTexts($pageId, new StoredPageTexts(
                $locale,
                $texts->title,
                $texts->slug,
                null,
                $texts->chapo,
                $texts->description,
                $texts->metaTitle,
                $texts->metaDescription,
                $texts->ogTitle,
                $texts->ogDescription,
                $texts->ogImageId,
                $texts->twitterCard,
                $texts->canonical,
                $texts->noindex,
                $texts->nofollow,
                $texts->translatedFields,
            ), $this->authorship->author());
            $this->urls->refreshPage($pageId, $locale);
            $report->warn(\sprintf('Page "%s" could not keep its address in %s: %s', $texts->title, $locale, $exception->getMessage()));
        }
    }
}
