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

namespace TheliaCMS\Sitemap;

use OpenStudio\CmsBundle\Sitemap\SitemapUrls;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Hook\Theme\ThemeHookInterface;
use TheliaCMS\Http\CoreUrls;

/**
 * Adds the CMS pages to the sitemap of the theme.
 *
 * A theme opens its sitemap by calling `theme_hook('sitemap.urls')`, and any
 * module answers there. That is what a section registry would have been, minus
 * the registry: the theme decides where the entries go and the module decides
 * what they are.
 *
 * The entries are written by the core (`SitemapUrls`); this keeps what is
 * Thelia's: the hook, its context, its language pattern and the guard on the address service.
 */
final readonly class SitemapThemeHook implements ThemeHookInterface
{
    public function __construct(
        private SitemapUrls $urls,
        private RequestStack $requestStack,
    ) {
    }

    public function supports(string $hookName): bool
    {
        return 'sitemap.urls' === $hookName;
    }

    public function render(string $hookName, array $parameters): string
    {
        $context = (string) ($parameters['context'] ?? '');

        // The theme splits its sitemap into contexts so a big catalogue can be
        // generated in pieces. Pages belong to the content one.
        if ('' !== $context && 'content' !== $context) {
            return '';
        }

        $requested = (string) ($parameters['lang'] ?? '');

        // A language is a code or a locale. Anything else matches no language, and
        // is refused before it can reach the key of the cache.
        if (1 !== preg_match('/^(?:[a-z]{2}(?:_[A-Z]{2})?)?$/', $requested)) {
            return '';
        }

        // Outside a request (the hook is also played from a command) Thelia has
        // no address to give, so there is no entry, and nothing worth keeping.
        if (null === CoreUrls::instance()) {
            return '';
        }

        return $this->urls->entries($requested, $this->requestStack->getMainRequest()?->getHost() ?? 'cli');
    }
}
