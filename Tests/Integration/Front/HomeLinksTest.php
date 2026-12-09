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

namespace TheliaCMS\Tests\Integration\Front;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Search\Front\CmsSearchController;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Tests\Contract\Front\HomeLinksContract;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\LangQuery;
use TheliaCMS\Sitemap\SitemapThemeHook;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Page\SavedDraft;
use TheliaCMS\TheliaCMS;

/**
 * Where the menu, the sitemap and the search link the home page of each language, on Thelia: on the root in both
 * (it answers in the language of the session). Commits, the FULLTEXT index of the search shows a row after it
 * only; the pages are removed afterwards.
 */
final class HomeLinksTest extends CmsIntegrationTestCase
{
    use HomeLinksContract;

    protected bool $useTransaction = false;

    private ?string $previousHome = null;

    /** @var array{0: string, 1: string} */
    private array $locales;

    protected function setUp(): void
    {
        parent::setUp();

        $active = [];

        foreach (LangQuery::create()->filterByActive(true)->orderByPosition()->find() as $lang) {
            $active[] = (string) $lang->getLocale();
        }

        if (\count($active) < 2) {
            self::markTestSkipped('this host has fewer than two active languages');
        }

        $this->locales = [$active[0], $active[1]];
        $this->previousHome = TheliaCMS::getConfigValue('home_page_id');
    }

    protected function tearDown(): void
    {
        TheliaCMS::setConfigValue('home_page_id', $this->previousHome ?? '0');
        $this->getService(SitemapCache::class)->invalidate();

        parent::tearDown();
    }

    protected function languagesOfTheSite(): array
    {
        return $this->locales;
    }

    protected function rootServesTheSecondLanguage(): bool
    {
        return true;
    }

    protected function aHomePageAndAnother(string $token): array
    {
        $home = $this->twoLanguages('Accueil '.$token);
        $other = $this->twoLanguages('Autre '.$token);
        TheliaCMS::setConfigValue('home_page_id', (string) $home);
        $this->getService(SitemapCache::class)->invalidate();

        return ['home' => $home, 'other' => $other];
    }

    protected function addressOfPage(int $pageId, string $locale): string
    {
        return (string) $this->getService(PageAddresses::class)->current($pageId, $locale);
    }

    protected function menuLinkOf(int $pageId, string $locale): ?string
    {
        return $this->getService(MenuTargetResolver::class)->resolve(new StoredMenuEntry(1, 1, 0, 0, 'page', $pageId, null, false, true, [], null, null), $locale)->url;
    }

    protected function sitemapOfTheSite(): string
    {
        return $this->getService(SitemapThemeHook::class)->render('sitemap.urls', ['context' => 'content', 'lang' => '']);
    }

    protected function searchLinksOf(string $word, string $locale): array
    {
        $requests = $this->getService(RequestStack::class);
        $request = Request::create('/recherche', 'GET', ['q' => $word]);
        $session = new Session(new MockArraySessionStorage());
        $session->setLang(LangQuery::create()->filterByLocale($locale)->findOne());
        $request->setSession($session);
        // The language of the visitor is read from the main request: it is the only one on the stack.
        $aside = [];

        while (null !== ($former = $requests->pop())) {
            array_unshift($aside, $former);
        }

        $requests->push($request);

        try {
            $html = (string) $this->getService(CmsSearchController::class)->search($request)->getContent();
        } finally {
            $requests->pop();

            foreach ($aside as $former) {
                $requests->push($former);
            }
        }

        preg_match_all('#class="cms-search__result-link"[^>]*href="([^"]+)"|href="([^"]+)"[^>]*class="cms-search__result-link"#', $html, $found, \PREG_SET_ORDER);

        return array_map(static fn (array $match): string => html_entity_decode('' !== $match[1] ? $match[1] : $match[2]), $found);
    }

    private function twoLanguages(string $title): int
    {
        $page = $this->createPage($title.' fr', $this->locales[0]);
        $id = (int) $page->getId();
        $second = $title.' second';
        SavedDraft::of($this->writer(), $page, $this->locales[1], new PageDraft(title: $second));
        $this->writer()->saveContent($id, $this->locales[1], Document::richText('<h2>'.$second.'</h2>'));
        $this->writer()->publish($id, $this->locales[1]);

        return $id;
    }
}
