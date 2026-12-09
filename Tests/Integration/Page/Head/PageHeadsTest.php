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

namespace TheliaCMS\Tests\Integration\Page\Head;

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageHeadContract;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Model\RewritingUrlQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Address\TheliaPageUrls;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\TheliaCMS;

/**
 * The head of a page over the ports of Thelia: the pages and their texts by Propel, the addresses of the
 * rewriting table of the core, the home page in the settings of the module.
 */
final class PageHeadsTest extends IntegrationTestCase
{
    use PageHeadContract;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
        // The rows a test database may hold on the addresses the contract writes.
        RewritingUrlQuery::create()->filterByView(TheliaCMS::PAGE_VIEW)->update(['Redirected' => null]);
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    protected function pageRows(): PageRows
    {
        return $this->getService(PropelPageRows::class);
    }

    protected function settingStore(): SettingStore
    {
        return $this->getService(ModuleConfigSettingStore::class);
    }

    protected function publishedPages(): PublishedPageRepository
    {
        return $this->getService(PublishedPageRepository::class);
    }

    protected function pageUrlsFor(Languages $languages, HostValues $host): PageUrls
    {
        return new TheliaPageUrls($languages);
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
}
