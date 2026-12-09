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

namespace TheliaCMS\Address;

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Languages;
use Thelia\Tools\URL;
use TheliaCMS\Http\CoreUrls;
use TheliaCMS\TheliaCMS;

/**
 * The absolute address of a page through the URL service of the core, which
 * remembers what it read: on the address the shop is browsed on, or on the
 * domain of the language when the shop serves one domain per language.
 *
 * Outside a request no URL service exists yet (a command, a message handler,
 * a component rendered before any service asked for it): no address is made
 * up, and the caller runs as a visit to the shop (`ConsoleRequest`) when it
 * needs one.
 */
final readonly class TheliaPageUrls implements PageUrls
{
    public function __construct(
        private Languages $languages,
    ) {
    }

    public function url(int $pageId, string $locale): ?string
    {
        return $this->urls([$pageId], $locale)[$pageId] ?? null;
    }

    public function path(int $pageId, string $locale): string
    {
        return (string) URL::getInstance()->retrieve(TheliaCMS::PAGE_VIEW, $pageId, $locale)->toString();
    }

    public function urls(array $pageIds, string $locale): array
    {
        $service = CoreUrls::instance();

        if (null === $service || [] === $pageIds) {
            return [];
        }

        if (\count($pageIds) > 1) {
            $service->preloadRewrittenUrls(TheliaCMS::PAGE_VIEW, $locale, $pageIds);
        }

        $domain = $this->languages->find($locale)?->domain;
        $base = rtrim($service->getBaseUrl(), '/');
        $urls = [];

        foreach ($pageIds as $pageId) {
            try {
                $url = $service->retrieve(TheliaCMS::PAGE_VIEW, $pageId, $locale)->rewrittenUrl;
            } catch (\Throwable) {
                continue;
            }

            // No rewritten address: the core falls back on `?view=`, which the
            // module never serves a page on.
            if (null === $url || '' === $url) {
                continue;
            }

            if (null !== $domain && str_starts_with($url, $base.'/')) {
                $url = rtrim($domain, '/').substr($url, \strlen($base));
            }

            $urls[$pageId] = $url;
        }

        return $urls;
    }
}
