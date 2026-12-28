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

namespace TheliaCMS\Tests\Integration\Content;

use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\ComponentScreenContract;
use OpenStudio\CmsBundle\Tests\Contract\Admin\ThemeComponentVariantContract;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\Map\LangTableMap;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The screens of the components on Thelia, in the layout of its back office: the contract of the screens (what they
 * show, what each gesture writes, what is refused), and what is this host's own: the forms of the generator, which only
 * Thelia serves until step 7, the notice that names the AI settings of Thelia, the components of the theme and the
 * Bootstrap modal of the form that adds a component to a page, which the layout of the back office drives itself.
 */
final class ComponentScreenContractTest extends AdminScreenTestCase
{
    use ComponentScreenContract;
    use ThemeComponentVariantContract;

    public function testTheScreensOfTheGeneratorArePresentWithItAndAbsentWithout(): void
    {
        $this->siteComponents()->save(PriceTable::component(), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();
        $candidate = $this->givenACandidate(PriceTable::component(), basedOn: 'Site:Other');

        $new = $this->openScreen(self::SITE.'/new');
        self::assertSame(1, $new->filterXPath('//form[contains(@action, "/site/generate")]')->count(), 'The request form.');
        self::assertSame(0, $new->filterXPath('//*[@data-testid="cms-site-component-unavailable"]')->count());
        self::assertSame(1, $this->openScreen(self::COMPONENTS)->filterXPath('//*[@data-testid="cms-components-new"]')->count(), 'The list offers a new component.');
        self::assertSame(1, $this->openScreen(self::COMPONENTS.'/Site:PriceTable')->filterXPath('//form[@data-testid="cms-site-component-change"]')->count(), 'A component of the site offers to change it.');
        self::assertSame(1, $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-change"]')->count(), 'A candidate offers to change it.');

        $this->ai->turnOff();

        $new = $this->openScreen(self::SITE.'/new');
        self::assertSame(0, $new->filterXPath('//form[contains(@action, "/site/generate")]')->count());
        self::assertStringContainsString('AI settings of Thelia', $new->filterXPath('//*[@data-testid="cms-site-component-unavailable"]')->text(''), 'The notice names the AI settings of the shop.');
        self::assertSame(0, $this->openScreen(self::COMPONENTS)->filterXPath('//*[@data-testid="cms-components-new"]')->count());
        self::assertSame(0, $this->openScreen(self::COMPONENTS.'/Site:PriceTable')->filterXPath('//form[@data-testid="cms-site-component-change"]')->count());
        self::assertStringContainsString('AI settings of Thelia', $this->lastBody(), 'The page of a component says the generator is off.');
        self::assertSame(0, $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-change"]')->count());
        self::assertSame(1, $this->lastScreen()->filterXPath('//form[@data-testid="cms-site-component-keep"]')->count(), 'Keeping calls no model: it stays.');
    }

    public function testTheGeneratorRouteIsServedByThisHostAndAsksTheRightToUseIt(): void
    {
        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View, AccessLevel::Update], CmsResources::CUSTOM_CODE => [AccessLevel::View, AccessLevel::Update]]);
        $notAllowed = $this->openScreen(self::SITE.'/new');

        self::assertSame(1, $notAllowed->filterXPath('//*[@data-testid="cms-site-component-not-allowed"]')->count(), 'Without the generator right, the screen says so.');
        self::assertSame(403, $this->sendRequest('POST', self::SITE.'/generate', ['_token' => $this->scriptToken($notAllowed), 'request' => 'A table of prices.']));
    }

    public function testAComponentOfTheThemeHasItsScreenToo(): void
    {
        $theme = null;

        foreach ($this->sectionCatalog()->all() as $name => $definition) {
            if ($definition instanceof ThemeComponentSection) {
                $theme = $name;

                break;
            }
        }

        if (null === $theme) {
            self::markTestSkipped('The theme of this host opens no component to pages.');
        }

        $screen = $this->openScreen(self::COMPONENTS.'/'.$theme);

        self::assertSame($theme, $screen->filterXPath('//*[contains(@class, "cms-content__bar")]//code')->first()->text(''));
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-copy"]')->count());
        self::assertSame('theme', $this->openScreen(self::COMPONENTS)->filterXPath(\sprintf('//*[@data-testid="cms-component-row-%s"]', $theme))->attr('data-origin'));
    }

    public function testTheModalThatAddsToAPageIsTheBootstrapOneTheLayoutOfTheBackOfficeDrives(): void
    {
        $screen = $this->openScreen(self::COMPONENTS.'/cms:richtext');

        self::assertSame(1, $screen->filterXPath('//*[@id="cms-component-add-dialog"][contains(@class, "modal")][contains(@class, "fade")]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-bs-toggle="modal"][@data-bs-target="#cms-component-add-dialog"]')->count(), 'Its button opens it.');
        self::assertSame(0, $screen->filterXPath('//script[contains(@src, "cms-admin.js")]')->count(), 'The layout of Thelia has its own script for modals: the one of the bundle is loaded by the layout of a Symfony host only.');
    }

    public function testTheFrameIsDrawnInTheLanguageTheScreensAreShownInNotInTheOneBeingEdited(): void
    {
        [$shown, $edited] = $this->twoLocales();
        $this->openScreen('/admin/cms/pages?edit_locale='.$edited);

        $screen = $this->openScreen(self::COMPONENTS.'/cms:richtext');

        self::assertSame($shown, $this->frameLocale($screen), 'The language of the screens: the language edited is the one of the page a section is added to.');
        self::assertSame($shown, (string) $screen->filterXPath('//*[@data-testid="cms-component-language"]/option[@selected]')->attr('value'));
    }

    public function testTheLanguageOfTheScreensTheSiteDoesNotHaveLeavesTheFirstLanguageChosenByDefault(): void
    {
        [$shown] = $this->twoLocales();
        $lang = LangQuery::create()->filterByLocale($shown)->findOne();
        self::assertNotNull($lang);
        $lang->setActive(0)->save();
        Lang::resetActiveLangsCache();
        Lang::resetDefaultLanguageCache();

        try {
            $screen = $this->openScreen(self::COMPONENTS.'/cms:richtext');
            $locales = $screen->filterXPath('//*[@data-testid="cms-component-language"]/option')->each(static fn (Crawler $option): string => (string) $option->attr('value'));

            self::assertSame($shown, $this->frameLocale($screen), 'The frame is drawn in the language of the screens all the same.');
            self::assertNotContains($shown, $locales, 'The site no longer has it.');
            self::assertNotSame([], $locales);
            self::assertSame($locales[0], (string) $screen->filterXPath('//*[@data-testid="cms-component-language"]/option[@selected]')->attr('value'), 'The first language of the site is the one chosen, not a language no page can be written in.');
        } finally {
            Lang::resetActiveLangsCache();
            Lang::resetDefaultLanguageCache();
        }
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function lastScreen(): Crawler
    {
        return $this->client->getCrawler();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function lastBody(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function signInWithRights(array $rights): void
    {
        $grants = [];

        foreach ($rights as $resource => $levels) {
            $grants[$resource] = array_map(static fn (AccessLevel $level): string => match ($level) {
                AccessLevel::View => AccessManager::VIEW,
                AccessLevel::Create => AccessManager::CREATE,
                AccessLevel::Update => AccessManager::UPDATE,
                AccessLevel::Delete => AccessManager::DELETE,
            }, $levels);
        }

        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin($grants));
    }

    protected function aThemeComponent(): string
    {
        return $this->openedByTheTheme('Molecules:Rating:Base');
    }

    protected function aThemeComponentWithoutVariant(): array
    {
        return [$this->openedByTheTheme('Layouts:Subheader:Base'), 'Breadcrumb'];
    }

    public function testARefusedVariantIsToldInTheLanguageOfTheBackOffice(): void
    {
        $source = $this->aThemeComponent();
        $this->makeAVariant($source, 'VariantDark');
        $this->openScreen(self::COMPONENTS.'?lang=fr_FR');

        self::assertSame(302, $this->makeAVariant($source, 'VariantDark'));
        self::assertStringContainsString('Le code « VariantDark » est déjà celui d’un composant du site.', $this->sayings($this->followTheRedirect()));

        [$refused] = $this->aThemeComponentWithoutVariant();
        self::assertStringContainsString('ne peut pas contenir « Fil d’Ariane ».', $this->openScreen(self::COMPONENTS.'/'.$refused)->text(''));
    }

    private function openedByTheTheme(string $component): string
    {
        if (null === $this->sectionCatalog()->find($component)) {
            self::markTestSkipped('The theme of this host does not open '.$component.' to pages.');
        }

        return $component;
    }

    protected function browseAsAnonymous(): void
    {
        $this->logOut();
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->getService(CmsPageAdminRepository::class);
    }

    protected function siteComponents(): SiteComponentRepository
    {
        return $this->getService(SiteComponentRepository::class);
    }

    protected function sectionCatalog(): SectionCatalog
    {
        return $this->getService(SectionCatalog::class);
    }

    protected function sectionAvailability(): SectionAvailability
    {
        return $this->getService(SectionAvailability::class);
    }

    protected function componentPreviewLink(): ComponentPreviewLink
    {
        return $this->getService(ComponentPreviewLink::class);
    }

    protected function generationLedger(): GenerationLedger
    {
        return $this->getService(GenerationLedger::class);
    }

    protected function tearDown(): void
    {
        // The switch-off is rolled back with the transaction, not in the pool of Propel: a test of the same process
        // that reads the language back would find it still off, and its own switch-off a no-op.
        parent::tearDown();

        LangTableMap::clearInstancePool();
        Lang::resetActiveLangsCache();
        Lang::resetDefaultLanguageCache();
    }

    protected function aLocaleSwitchedOff(): string
    {
        $off = LangQuery::create()->filterById(Lang::getDefaultLanguage()->getId(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($off, 'The shop of the tests has a second language.');
        $off->setActive(0)->save();

        return (string) $off->getLocale();
    }

    protected function bumpDraftVersion(int $pageId, string $locale): void
    {
        $this->getPropelConnection()->exec(\sprintf("UPDATE cms_page_content SET draft_version = draft_version + 1 WHERE page_id = %d AND locale = '%s'", $pageId, $locale));
    }

    protected function giveTheCandidateTheId(int $candidate, int $id): void
    {
        $connection = $this->getPropelConnection();
        $connection->exec(\sprintf('DELETE FROM cms_page_generation WHERE id = %d AND id <> %d', $id, $candidate));
        $connection->exec(\sprintf('UPDATE cms_page_generation SET id = %d WHERE id = %d', $id, $candidate));
    }

    protected function publishedHtml(int $pageId, string $locale): ?string
    {
        CmsPageContentTableMap::clearInstancePool();

        return CmsPageContentQuery::create()->filterByPageId($pageId)->filterByLocale($locale)->findOne()?->getPublishedHtml();
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}
