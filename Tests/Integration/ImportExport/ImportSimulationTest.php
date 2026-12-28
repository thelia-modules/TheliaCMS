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

namespace TheliaCMS\Tests\Integration\ImportExport;

use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportSimulationContract;
use Thelia\Model\ConfigQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Vitrine\ShowcasePriceDisplay;

/**
 * Outside the transaction of the suite: Propel nests by counting, and a rollback inside it would take nothing back. What
 * the imports of the test wrote is deleted afterwards.
 */
final class ImportSimulationTest extends CmsIntegrationTestCase
{
    use ImportSimulationContract;
    use TransfersATheliaSite;

    private const array TABLES = ['cms_page', 'cms_page_type', 'cms_component', 'cms_menu', 'cms_form', 'cms_tag'];

    protected bool $useTransaction = false;

    /** @var array<string, int> */
    private array $last = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::TABLES as $table) {
            $this->last[$table] = (int) $this->rowsOfTheSite('SELECT COALESCE(MAX(id), 0) AS last FROM '.$table)[0]['last'];
        }
    }

    protected function tearDown(): void
    {
        $this->writeOnTheSite(\sprintf("DELETE FROM rewriting_url WHERE view IN ('cmspage', 'cms-page') AND view_id > %d", $this->last['cms_page']));

        foreach ($this->last as $table => $id) {
            $this->writeOnTheSite(\sprintf('DELETE FROM %s WHERE id > %d', $table, $id));
        }

        $this->forgetWhatIsInMemory();

        parent::tearDown();
    }

    /**
     * The showcase mode of a file changes how the shop shows its prices: a setting Thelia keeps in memory.
     */
    public function testTheShopReadsItsOwnSettingsAgainOnceASimulationIsTakenBack(): void
    {
        $before = ConfigQuery::read(ShowcasePriceDisplay::CORE_SETTING);
        self::assertNotSame(ShowcasePriceDisplay::NO_PRICE, $before, 'The shop shows prices, or this test proves nothing.');

        $this->serviceOfTheSite(SiteImporter::class)->simulate($this->file(), new ImportOptions(withSettings: true));

        self::assertSame($before, ConfigQuery::read(ShowcasePriceDisplay::CORE_SETTING));
    }

    protected function whatTheHostKeeps(): array
    {
        $rows = [];

        foreach (['rewriting_url', 'module_config', 'module_config_i18n', 'config', 'profile', 'profile_i18n', 'profile_resource', 'profile_module', 'admin_log'] as $table) {
            $rows[$table] = $this->rowsOfTheSite('SELECT * FROM '.$table.' ORDER BY 1, 2');
        }

        return $rows;
    }
}
