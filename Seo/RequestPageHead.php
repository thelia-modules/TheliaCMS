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

namespace TheliaCMS\Seo;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use TheliaCMS\TheliaCMS;

/**
 * The head of the CMS page a request is about, for what SEOne asks halfway through the rendering: the one
 * the view listener put on the request, else computed (a page asked for outside the view that renders it,
 * a request built by hand).
 *
 * Registered with the SEOne classes that read it.
 */
final readonly class RequestPageHead
{
    public function __construct(
        private RequestStack $requestStack,
        private PublishedPageRepository $pages,
        private PageHeads $heads,
        private Languages $languages,
    ) {
    }

    /**
     * The head of the page a request designates by its view and its page id; null for any other view.
     */
    public function of(Request $request): ?PageHead
    {
        $head = $request->attributes->get(TheliaCMS::PAGE_HEAD_ATTRIBUTE);

        if ($head instanceof PageHead) {
            return $head;
        }

        if (TheliaCMS::PAGE_VIEW !== $request->attributes->get('_view')) {
            return null;
        }

        $pageId = $request->query->getInt(TheliaCMS::PAGE_VIEW.'_id');

        return $pageId > 0 ? $this->compute($pageId, $request) : null;
    }

    /**
     * The head of a page by its id: the one of the main request when it is for that page, else computed.
     * A draft has a head too, the preview shows it.
     */
    public function forPage(int $pageId): ?PageHead
    {
        $request = $this->requestStack->getMainRequest();
        $head = $request?->attributes->get(TheliaCMS::PAGE_HEAD_ATTRIBUTE);

        if ($head instanceof PageHead && $head->pageId === $pageId) {
            return $head;
        }

        return $this->compute($pageId, $request);
    }

    private function compute(int $pageId, ?Request $request): ?PageHead
    {
        $locale = $this->languages->visitor()->locale;
        $page = $this->pages->find($pageId, $locale) ?? $this->pages->draft($pageId, $locale);

        if (null === $page) {
            return null;
        }

        // The page served in place of an address that does not exist says so on the request.
        $standIn = $pageId === (int) $request?->attributes->get(TheliaCMS::STAND_IN_PAGE_ATTRIBUTE);

        return $this->heads->of($page, $standIn);
    }
}
