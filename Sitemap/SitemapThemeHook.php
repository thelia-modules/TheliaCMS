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

        return self::oneEntryPerAddress(
            $this->urls->entries($requested, $this->requestStack->getMainRequest()?->getHost() ?? 'cli'),
        );
    }

    /**
     * The home page answers on the root of the site: on a shop with one address for every language, it is the
     * same address once per language. It is listed once, with its latest publication date, and languages that
     * share an address are not alternates of one another. A shop where each language has its own address gets
     * the text of the core back as it is.
     */
    private static function oneEntryPerAddress(string $xml): string
    {
        if (!preg_match_all('#<url>.*?</url>#s', $xml, $matches)) {
            return $xml;
        }

        $entries = [];

        foreach ($matches[0] as $entry) {
            preg_match('#<loc>(.*?)</loc>#s', $entry, $address);
            $entry = self::oneAlternatePerAddress($entry);
            $kept = $entries[$address[1]] ?? null;

            $entries[$address[1]] = null === $kept || self::publishedAt($entry) > self::publishedAt($kept) ? $entry : $kept;
        }

        return implode("\n", $entries);
    }

    private static function oneAlternatePerAddress(string $entry): string
    {
        preg_match_all('#\n    <xhtml:link [^>]*href="([^"]*)"/>#', $entry, $alternates);

        $addresses = array_unique($alternates[1]);

        if (\count($addresses) === \count($alternates[1])) {
            return $entry;
        }

        // One address for every language: there is no alternate to give.
        $kept = 1 === \count($addresses) ? [] : array_intersect_key($alternates[0], $addresses);

        return str_replace(implode('', $alternates[0]), implode('', $kept), $entry);
    }

    private static function publishedAt(string $entry): \DateTimeImmutable
    {
        preg_match('#<lastmod>(.*?)</lastmod>#', $entry, $date);

        return new \DateTimeImmutable($date[1]);
    }
}
