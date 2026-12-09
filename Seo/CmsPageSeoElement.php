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

use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\Head\PageHeadCrumb;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\HostValues;
use SEOne\Service\SeoDefaultModels\SeoElementInterface;
use SEOne\Service\SeoDefaultModels\SEOneMicroDataTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Domain\Localization\Service\LangService;
use TheliaCMS\TheliaCMS;

/**
 * Teaches SEOne about the `cmspage` view, from the head of the page the core
 * computed (PageHeads): the one of the request when it is for this page, else
 * computed here (a page asked for outside the view that renders it).
 *
 * Registered from TheliaCMS::configureServices() only when SEOne is installed:
 * the class implements one of its interfaces, so autodiscovery would fatal on a
 * site running without it.
 */
readonly class CmsPageSeoElement implements SeoElementInterface
{
    use SEOneMicroDataTrait;

    public function __construct(
        private HostValues $host,
        LangService $langService,
        EventDispatcherInterface $eventDispatcher,
        private PageRows $pageRows,
        private RequestPageHead $heads,
    ) {
        $this->setDependencies(langService: $langService, dispatcher: $eventDispatcher);
    }

    public function supports(string $view): bool
    {
        return $view === $this->getView();
    }

    public function getIdentifier(): string
    {
        return TheliaCMS::PAGE_VIEW.'_id';
    }

    public function getView(): string
    {
        return TheliaCMS::PAGE_VIEW;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function getSeoPageTitle($id): string
    {
        return $this->headOf($id)->title ?? $this->host->siteName();
    }

    public function getSeoPageDesc($id): string
    {
        return $this->headOf($id)->description ?? $this->host->siteDescription();
    }

    public function getSeoPageH1($id, string $type): string
    {
        $texts = $this->textsOf($id);

        return $this->firstNonEmpty($texts, $this->host->siteName());
    }

    public function getSeoMicroData($id, string $type, array $params = []): string
    {
        $head = $this->headOf($id);

        // Nothing to describe, and nothing handed on: SEOne builds its event
        // with whatever it is given and its constructor refuses null, so an
        // unknown page id would turn the 404 page into a 500.
        if (null === $head) {
            return '';
        }

        return $this->getScriptsTag($head->structuredData, $type, $id);
    }

    /**
     * Ancestors first, the page itself last: the trail the head computed (an
     * ancestor a visitor cannot open and the home page left out, the home page
     * itself with none).
     */
    public function getSeoBreadcrumb($id): array
    {
        return array_map(
            static fn (PageHeadCrumb $crumb): array => ['url' => $crumb->url, 'title' => $crumb->title],
            $this->headOf($id)->breadcrumb ?? [],
        );
    }

    private function headOf(int|string|null $id): ?PageHead
    {
        return null === $id || '' === $id || 0 === (int) $id ? null : $this->heads->forPage((int) $id);
    }

    private function textsOf(int|string|null $id): ?string
    {
        if (null === $id || '' === $id || 0 === (int) $id || null === $this->pageRows->find((int) $id)) {
            return null;
        }

        return $this->pageRows->textsIn((int) $id, $this->langService->getLocale())->title;
    }

    private function firstNonEmpty(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (null !== $candidate && '' !== trim($candidate)) {
                return $candidate;
            }
        }

        return '';
    }
}
