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

use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Contract\Front\HomeAndSwitcherContract;
use OpenStudio\CmsBundle\Tests\Contract\Front\PageServingContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Thelia\Core\HttpFoundation\Request as TheliaRequest;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Core\SharedCache\SharedCacheMode;
use Thelia\Core\TheliaKernel;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\RewritingUrlQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Locale\AlternateUrls;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * The pages of the site through the whole cycle of the Thelia kernel, over the Propel ports. Every row of
 * the contract is played, the shared cache of the core off (the module writes the headers then).
 */
final class PageServingTest extends CmsIntegrationTestCase
{
    use HomeAndSwitcherContract;
    use PageServingContract;

    private const array SETTINGS = [CmsSettings::HOME_PAGE, CmsSettings::NOT_FOUND_PAGE, CmsSettings::MAINTENANCE_ACTIVE, CmsSettings::HTTP_CACHE_TTL];

    /** @var array<string, string|null> */
    private array $previous = [];

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
        RewritingUrlQuery::create()->filterByView(TheliaCMS::PAGE_VIEW)->update(['Redirected' => null]);
        $this->useAnInstalledFrontTheme();

        // French first, English second, as the contract has the site (rolled back with the test).
        LangQuery::create()->filterByLocale(['fr_FR', 'en_US'], Criteria::NOT_IN)->update(['Active' => 0, 'ByDefault' => 0]);
        LangQuery::create()->filterByLocale('en_US')->update(['Active' => 1, 'ByDefault' => 0, 'Position' => 2]);
        LangQuery::create()->filterByLocale('fr_FR')->update(['Active' => 1, 'Visible' => 1, 'ByDefault' => 1, 'Position' => 1]);
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();

        if (class_exists(SharedCacheMode::class)) {
            ConfigQuery::write(SharedCacheMode::CONFIG_KEY, SharedCacheMode::DISABLED->value);
        }

        foreach (self::SETTINGS as $key) {
            $this->previous[$key] = TheliaCMS::getConfigValue($key);
            TheliaCMS::setConfigValue($key, '');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $key => $value) {
            TheliaCMS::setConfigValue($key, $value);
        }

        ConfigQuery::resetCache();
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    protected function visit(string $method, string $uri, array $server = []): Response
    {
        return $this->handle($method, $uri, $server);
    }

    protected function visitInEnglish(string $uri): Response
    {
        return $this->handle('GET', $uri.('/' === $uri ? '?lang=en' : (str_contains($uri, '?') ? '&' : '?').'lang=en'));
    }

    protected function rootServesEnglish(): bool
    {
        return true;
    }

    protected function alternatesOf(?int $pageId, string $visitor): array
    {
        // The request of the page is the only one on the stack: the language of the visitor is read from the main request.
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
            return $this->getService(AlternateUrls::class)->all();
        } finally {
            $stack->pop();

            foreach (array_reverse($replaced) as $request) {
                $stack->push($request);
            }
        }
    }

    /** Since 3.4.4 Thelia opens the session on its first write; before, it opened one for every visitor. */
    protected function sharesAVisitorWithNoSession(): bool
    {
        return version_compare(TheliaKernel::THELIA_VERSION, '3.4.4', '>=');
    }

    protected function sessionCookie(): string
    {
        return $this->sessionName().'=abc';
    }

    /** The sessions of the test environment do not have the name PHP gives by default. */
    private function sessionName(): string
    {
        return (new MockArraySessionStorage())->getName();
    }

    protected function settingStore(): SettingStore
    {
        return $this->getService(ModuleConfigSettingStore::class);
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

    /**
     * @param array<string, string> $server
     */
    private function handle(string $method, string $uri, array $server = []): Response
    {
        $request = Request::create('http://localhost'.$uri, $method, [], isset($server['HTTP_COOKIE']) ? [$this->sessionName() => 'abc'] : [], [], $server);

        return self::$kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);
    }
}
