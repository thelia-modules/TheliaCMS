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
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;
use Thelia\Model\LangQuery;
use Thelia\Model\ModuleConfigQuery;
use Thelia\Model\ProfileQuery;
use TheliaCMS\Settings\EditorProfileSeeder;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaCMS\TheliaCMS;

/**
 * The HTML of the settings screen as `main` printed it before it moved to the core (tokens and versions normalised,
 * only what the screen prints itself). Recorded with `RECORD_ADMIN_BYTES=1`, compared otherwise.
 */
final class SettingsScreenBytesTest extends AdminScreenTestCase
{
    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    public function testAShopWithoutTheEditorProfileIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Commerce, false);

        $this->check('settings-shop.html', $this->html());
    }

    public function testAShopWithTheEditorProfileIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Commerce, true);

        $this->check('settings-shop-profile.html', $this->html());
    }

    public function testAShowcaseWithoutTheEditorProfileIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Showcase, false);

        $this->check('settings-showcase.html', $this->html());
    }

    public function testAShowcaseWithTheEditorProfileIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Showcase, true);

        $this->check('settings-showcase-profile.html', $this->html());
    }

    public function testTheAiTurnedOffForEveryUsageIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Commerce, false);
        $this->ai->turnOff(AiUnavailability::Disabled);

        $this->check('settings-ai-off.html', $this->html());
    }

    public function testTheAiWithoutAModelForEveryUsageIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Commerce, false);
        $this->ai->turnOff(AiUnavailability::NoModel);

        $this->check('settings-ai-no-model.html', $this->html());
    }

    public function testTheScreenInFrenchIsPrintedAsBefore(): void
    {
        $this->prepare(SiteMode::Commerce, false);

        $this->check('settings-fr.html', $this->html('?lang=fr_FR'));
    }

    private function prepare(SiteMode $mode, bool $profile): void
    {
        // What the screen prints depends on the settings in the table, which a test earlier in a full run may have left: the
        // ones the screen shows start from nothing, as they did when the screens were recorded.
        $store = new ModuleConfigSettingStore();

        foreach ([CmsSettings::NOT_FOUND_PAGE, CmsSettings::MAINTENANCE_ACTIVE, CmsSettings::MAINTENANCE_ALLOWLIST, CmsSettings::MAINTENANCE_PAGE, CmsSettings::TRASH_RETENTION_DAYS, CmsSettings::HTTP_CACHE_TTL, GeneratorSettings::MAX_TOKENS, GeneratorSettings::WEB_FETCH, GeneratorSettings::COMPONENT_MAKING, GeneratorSettings::AI_LABEL, GeneratorSettings::TEXT_MAX_TOKENS, 'csp_mode', 'csp_hosts'] as $name) {
            $store->delete($name);
        }

        TheliaCMS::setConfigValue(CmsSettings::SITE_MODE, $mode->value);
        ModuleConfigQuery::resetConfigCache();

        $seeder = $this->getService(EditorProfileSeeder::class);

        if ($profile) {
            $seeder->seed();
        } else {
            ProfileQuery::create()->filterByCode(EditorProfileSeeder::CODE)->delete();
        }
    }

    private function html(string $query = ''): string
    {
        $this->screen('/admin/cms/settings'.$query);

        return $this->normalise((string) $this->client->getResponse()->getContent());
    }

    private function normalise(string $html): string
    {
        $html = (string) preg_replace('/(name="_token"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="_token")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="[a-z_]+\[_token\]"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="[a-z_]+\[_token\]")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="bo-token" content=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/\?v=[0-9a-f]{12}/', '?v=VERSION', $html);

        $parts = [];

        foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
            if (1 === preg_match($pattern, $html, $found)) {
                $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
            }
        }

        return implode("\n", $parts);
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            file_put_contents($file, $actual);
            self::markTestSkipped('recorded');
        }

        self::assertSame(self::withoutTheRequiredClassOfChoiceLabels($this->withTheLocaleParameter((string) file_get_contents($file))), self::withoutTheRequiredClassOfChoiceLabels($actual));
    }

    /**
     * The one difference the move to the core makes: the header links name the language by its locale
     * (`edit_locale=en_US`) where `main` named it by its id (`edit_language_id=2`).
     */
    private function withTheLocaleParameter(string $recorded): string
    {
        $locale = static fn (string $id): string => (string) LangQuery::create()->findPk((int) $id)?->getLocale();

        return (string) preg_replace_callback('/edit_language_id=(\d+)/', static fn (array $found): string => 'edit_locale='.$locale($found[1]), $recorded);
    }
}
