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

namespace TheliaCMS\Tests\Integration\ReadApi;

use OpenStudio\CmsBundle\Menu\CmsMenuProvider;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Head\PageHeadNormalizer;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\ReadApi\MenuPayload;
use OpenStudio\CmsBundle\ReadApi\PagePayload;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteStylesheets;
use OpenStudio\CmsBundle\Settings\SiteStylesPlaceWriter;
use OpenStudio\CmsBundle\Tests\Contract\ReadApi\MenuPayloadContract;
use OpenStudio\CmsBundle\Tests\Contract\ReadApi\PagePayloadContract;
use OpenStudio\CmsBundle\Twig\AiLabelExtension;
use OpenStudio\CmsBundle\Twig\CmsExtension;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Request as TheliaRequest;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\ModuleConfigQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Generation\TheliaProvenanceMarks;
use TheliaCMS\Locale\AlternateUrls;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Page\Document\PropelPageDocuments;
use TheliaCMS\Page\PropelPageTypeRows;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * What the read API says of a page and of a menu, over the Propel ports. The payload services have no consumer on
 * Thelia (no route), so the container drops them: they are built here from the services they are wired from.
 */
final class ReadPayloadTest extends CmsIntegrationTestCase
{
    use MenuPayloadContract;
    use PagePayloadContract;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
        LangQuery::create()->filterByLocale(['fr_FR', 'en_US'], Criteria::NOT_IN)->update(['Active' => 0, 'ByDefault' => 0]);
        LangQuery::create()->filterByLocale('en_US')->update(['Active' => 1, 'ByDefault' => 0, 'Position' => 2]);
        LangQuery::create()->filterByLocale('fr_FR')->update(['Active' => 1, 'Visible' => 1, 'ByDefault' => 1, 'Position' => 1]);
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();
        ModuleConfigQuery::resetConfigCache();
    }

    protected function tearDown(): void
    {
        ModuleConfigQuery::resetConfigCache();
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    protected function payload(): PagePayload
    {
        return new PagePayload(
            $this->getService(CmsPageRenderer::class),
            $this->getService(CmsExtension::class),
            $this->getService(AiLabelExtension::class),
            $this->getService(TheliaProvenanceMarks::class),
            $this->stylesheets(),
            $this->normalizer(),
            $this->getService(AlternateUrls::class),
        );
    }

    protected function pages(): PublishedPageRepository
    {
        return $this->getService(PublishedPageRepository::class);
    }

    protected function heads(): PageHeads
    {
        return $this->getService(PageHeads::class);
    }

    protected function normalizer(): PageHeadNormalizer
    {
        return new PageHeadNormalizer();
    }

    protected function stylesheets(): SiteStylesheets
    {
        // Single use: the container wired it into the writer of the stylesheets, which is where it is read.
        $stylesheets = (new \ReflectionProperty(SiteStylesPlaceWriter::class, 'stylesheets'))->getValue($this->getService(SiteStylesPlaceWriter::class));
        self::assertInstanceOf(SiteStylesheets::class, $stylesheets);

        return $stylesheets;
    }

    protected function settings(): SettingStore
    {
        return $this->getService(ModuleConfigSettingStore::class);
    }

    protected function pageTypes(): PageTypeRows
    {
        return $this->getService(PropelPageTypeRows::class);
    }

    protected function documents(): PageDocuments
    {
        return $this->getService(PropelPageDocuments::class);
    }

    protected function menuPayload(): MenuPayload
    {
        return new MenuPayload($this->getService(CmsMenuProvider::class));
    }

    protected function menus(): MenuRows
    {
        return $this->getService(PropelMenuRows::class);
    }

    protected function menuCache(): MenuCache
    {
        return $this->getService(MenuCache::class);
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();

        return (int) $page->getId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $content = new CmsPageContent();
        $content->fromArray(['page_id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $content->save();
    }

    protected function writeAddress(int $pageId, string $locale, string $address): void
    {
        (new TheliaPageAddresses())->write($pageId, $locale, $address);
    }

    protected function inRequestOf(?int $pageId, string $visitor, \Closure $then): mixed
    {
        $stack = $this->getService(RequestStack::class);
        $replaced = [];

        while (null !== ($popped = $stack->pop())) {
            $replaced[] = $popped;
        }

        $request = TheliaRequest::create(null === $pageId ? '/panier' : '/'.$pageId.'?'.TheliaCMS::PAGE_VIEW.'_id='.$pageId);

        if (null !== $pageId) {
            $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);
            $request->attributes->set(TheliaCMS::PAGE_VIEW.'_id', $pageId);
        }

        $session = new Session(new MockArraySessionStorage());
        $session->setLang(LangQuery::create()->filterByLocale($visitor)->findOne());
        $request->setSession($session);
        $stack->push($request);

        try {
            return $then();
        } finally {
            $stack->pop();

            foreach (array_reverse($replaced) as $request) {
                $stack->push($request);
            }
        }
    }
}
