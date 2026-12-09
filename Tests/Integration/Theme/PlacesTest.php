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

namespace TheliaCMS\Tests\Integration\Theme;

use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\SiteTypography;
use OpenStudio\CmsBundle\Tests\Contract\Theme\PlacesContract;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Thelia\Domain\Localization\Service\LangService;
use Thelia\Model\LangQuery;
use Thelia\Model\ModuleConfigQuery;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Script\PropelScriptRows;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The places the core writes, on the Thelia host: the service of the core, over the Propel adapters.
 */
final class PlacesTest extends CmsIntegrationTestCase
{
    use PlacesContract;

    protected function setUp(): void
    {
        parent::setUp();

        ModuleConfigQuery::resetConfigCache();
        $this->visitIn('fr_FR');
    }

    protected function tearDown(): void
    {
        $this->visitIn('fr_FR');
        ModuleConfigQuery::resetConfigCache();

        parent::tearDown();
    }

    protected function places(): PlaceWriters
    {
        return $this->getService(PlaceWriters::class);
    }

    protected function settings(): SettingStore
    {
        return $this->getService(ModuleConfigSettingStore::class);
    }

    protected function setTypography(array $values): void
    {
        $this->getService(SiteStyles::class)->saveTypography(SiteTypography::fromArray($values, new FontStacks()));
    }

    protected function setFooterMenu(bool $on): void
    {
        $this->settings()->set('footer_menu_hook', $on ? '1' : '0');
    }

    protected function components(): SiteComponentRepository
    {
        return $this->getService(SiteComponentRepository::class);
    }

    protected function scripts(): ScriptRows
    {
        return $this->getService(PropelScriptRows::class);
    }

    protected function headerZone(): HeaderZone
    {
        return $this->getService(HeaderZone::class);
    }

    protected function zoneContents(): PageContentRows
    {
        return $this->getService(PropelPageContentRows::class);
    }

    protected function menus(): MenuRows
    {
        return $this->getService(PropelMenuRows::class);
    }

    protected function menuCache(): MenuCache
    {
        return $this->getService(MenuCache::class);
    }

    protected function visitIn(string $locale): void
    {
        $lang = LangQuery::create()->findOneByLocale($locale);
        self::assertNotNull($lang);
        $this->getService(LangService::class)->setLang($lang);
    }

    protected function writerOf(string $class): PlaceWriter
    {
        $writer = $this->getService($class);
        self::assertInstanceOf(PlaceWriter::class, $writer);

        return $writer;
    }
}
