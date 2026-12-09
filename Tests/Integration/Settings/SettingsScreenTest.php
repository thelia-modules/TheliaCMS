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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Generation\Ai\AiUnavailability;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;
use OpenStudio\CmsBundle\Tests\Contract\Admin\SettingsScreenContract;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\ConfigQuery;
use Thelia\Model\LangQuery;
use Thelia\Model\ModuleConfigQuery;
use Thelia\Model\ProfileQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Settings\EditorProfileSeeder;
use TheliaCMS\Tests\Integration\Form\ReadsTheAdminLog;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The settings screen on Thelia, in the layout of its back office: the contract of the screen, and what is the shop's own:
 * the site mode and what follows it, the profile of editors, the card of the generator, the links to the other screens.
 */
final class SettingsScreenTest extends AdminScreenTestCase
{
    use ReadsTheAdminLog;
    use SettingsScreenContract;

    protected function tearDown(): void
    {
        parent::tearDown();

        ConfigQuery::resetCache();
    }

    public function testTheShopOffersTheModeAndTheCardOfTheGeneratorWithTheLinkToItsSettings(): void
    {
        $screen = $this->openScreen(self::SETTINGS);

        self::assertSame(2, $screen->filterXPath('//input[@name="cms_settings[siteMode]"]')->count(), 'Shop and showcase.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-settings-generator"]')->count());
        self::assertSame('/admin/configuration/ai/usages', $screen->filterXPath('//*[@data-testid="cms-settings-effort-help"]//a')->attr('href'));
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-settings-ai-unavailable"]')->count(), 'The AI is available: no notice.');
    }

    public function testTheLinksToTheOtherScreensOfTheCmsAreDrawn(): void
    {
        $screen = $this->openScreen(self::SETTINGS);

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-settings-page-types"]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-settings-header-zone"]')->count());
        self::assertStringContainsString('edit_locale=', (string) $screen->filterXPath('//*[@data-testid="cms-settings-header-zone"]')->attr('href'));
        self::assertGreaterThan(0, $screen->filterXPath('//input[@data-cms-picker]')->count(), 'The pages are searched by the picker.');
    }

    public function testSavingTheShowcaseModeCreatesTheEditorProfileAndSaysSo(): void
    {
        ProfileQuery::create()->filterByCode(EditorProfileSeeder::CODE)->delete();
        $form = $this->theForm();
        $form['cms_settings[siteMode]'] = SiteMode::Showcase->value;

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertTrue($this->settings()->isShowcase());
        self::assertNotNull(ProfileQuery::create()->findOneByCode(EditorProfileSeeder::CODE));
        $notice = $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->text('');
        self::assertStringContainsString('"Editor" profile has been created', $notice);
    }

    public function testSavingTheShopModeCreatesNoProfile(): void
    {
        ProfileQuery::create()->filterByCode(EditorProfileSeeder::CODE)->delete();
        $form = $this->theForm();
        $form['cms_settings[siteMode]'] = SiteMode::Commerce->value;

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertNull(ProfileQuery::create()->findOneByCode(EditorProfileSeeder::CODE));
        self::assertStringNotContainsString('profile has been created', $this->followTheRedirect()->text(''));
    }

    public function testASecondSaveInShowcaseModeCreatesNothingAndSaysNothing(): void
    {
        $this->getService(EditorProfileSeeder::class)->seed();
        $form = $this->theForm();
        $form['cms_settings[siteMode]'] = SiteMode::Showcase->value;

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringNotContainsString('profile has been created', $this->followTheRedirect()->text(''));
    }

    public function testTheScreenSaysWhetherTheEditorProfileExists(): void
    {
        $this->getService(EditorProfileSeeder::class)->seed();
        self::assertSame(1, $this->openScreen(self::SETTINGS)->filterXPath('//p[contains(., "profile exists")]')->count());

        ProfileQuery::create()->filterByCode(EditorProfileSeeder::CODE)->delete();
        self::assertSame(0, $this->openScreen(self::SETTINGS)->filterXPath('//p[contains(., "profile exists")]')->count());
    }

    public function testTheGeneratorSettingsAreSavedFromTheScreen(): void
    {
        $form = $this->theForm();
        $form['cms_settings[generatorMaxTokens]'] = '4096';
        $form['cms_settings[textMaxTokens]'] = '3000';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(4096, $this->generator()->maxTokens());
        self::assertSame(3000, $this->generator()->textMaxTokens());
    }

    public function testTheAiLabelAndTheComponentMakingAreSavedAndShown(): void
    {
        $form = $this->theForm();
        $this->tick($form, 'cms_settings[aiLabel]');
        $this->tick($form, 'cms_settings[generatorComponentMaking]');
        $form['cms_settings[generatorMaxTokens]'] = '5000';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertTrue($this->generator()->showsAiLabel());
        self::assertTrue($this->generator()->componentMaking());
        $shown = $this->followTheRedirect();
        self::assertSame('5000', $shown->filterXPath('//input[@name="cms_settings[generatorMaxTokens]"]')->attr('value'));
        self::assertTrue($shown->filterXPath('//input[@name="cms_settings[aiLabel]"]')->attr('checked') !== null);
    }

    public function testTheModeSavedIsTheModeShown(): void
    {
        $form = $this->theForm();
        $form['cms_settings[siteMode]'] = SiteMode::Showcase->value;
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $checked = $this->followTheRedirect()->filterXPath('//input[@name="cms_settings[siteMode]"][@checked]');

        self::assertSame(1, $checked->count());
        self::assertSame(SiteMode::Showcase->value, $checked->attr('value'));
    }

    public function testTheLanguageBeingEditedIsCarriedToTheLinksAndToThePicker(): void
    {
        $other = LangQuery::create()->filterByLocale($this->locale(), \Propel\Runtime\ActiveQuery\Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        $screen = $this->openScreen(self::SETTINGS.'?edit_locale='.$other->getLocale());

        self::assertStringContainsString('edit_locale='.$other->getLocale(), (string) $screen->filterXPath('//*[@data-testid="cms-settings-header-zone"]')->attr('href'));
        self::assertStringContainsString('locale='.$other->getLocale(), (string) $screen->filterXPath('//input[@name="cms_settings[notFoundPageId]"]')->attr('data-cms-picker'));
    }

    public function testTheCardSaysWhyTheAiIsNotAvailable(): void
    {
        $this->ai->turnOff(AiUnavailability::NoModel);

        $notice = $this->openScreen(self::SETTINGS)->filterXPath('//*[@data-testid="cms-settings-generator"]//*[@data-testid="cms-settings-ai-unavailable"]');

        self::assertSame(1, $notice->count());
        self::assertStringContainsString('No connection or model set up', $notice->text(''));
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

    protected function signInWithAccess(string $resource, AccessLevel $access): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            $resource => [\constant(AccessManager::class.'::'.strtoupper($access->name))],
        ]));
    }

    protected function pageRows(): PageRows
    {
        return $this->getService(PropelPageRows::class);
    }

    protected function settings(): CmsSettings
    {
        ModuleConfigQuery::resetConfigCache();

        return $this->getService(CmsSettings::class);
    }

    protected function contentSecurityPolicy(): ContentSecurityPolicySettings
    {
        ModuleConfigQuery::resetConfigCache();

        return $this->getService(ContentSecurityPolicySettings::class);
    }

    protected function visitAnonymouslyFrom(string $address, string $path): int
    {
        ModuleConfigQuery::resetConfigCache();
        $this->logOut();
        $this->client->request('GET', $path, [], [], ['REMOTE_ADDR' => $address]);

        return $this->client->getResponse()->getStatusCode();
    }

    private function generator(): GeneratorSettings
    {
        ModuleConfigQuery::resetConfigCache();

        return $this->getService(GeneratorSettings::class);
    }
}
