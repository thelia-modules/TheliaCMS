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
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SiteRoundTripContract;
use Thelia\Model\ModuleConfigQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * The export file is the backup of a site. What it has to hold is not "most of
 * the content" but all of it: emptying the tables and importing the file back
 * has to give the same site.
 *
 * This is the test that used to be a manual procedure.
 */
final class SiteRoundTripTest extends CmsIntegrationTestCase
{
    use SiteRoundTripContract;
    use TransfersATheliaSite;

    public function testTheModelKeysOfAnEarlierFileAreIgnoredAndNothingFailsOnThem(): void
    {
        $file = $this->getService(SiteExporter::class)->export();
        $file['settings']['generator_model'] = 'claude-opus-5-5';
        $file['settings']['generator_text_model'] = 'claude-haiku-5';
        $file['settings']['generator_effort'] = 'max';

        $report = $this->getService(SiteImporter::class)->import(SiteDocument::fromArray($file), new ImportOptions(withSettings: true));

        ModuleConfigQuery::resetConfigCache();
        self::assertSame([], $report->warnings(), 'The keys of a setting that no longer exists are no reason to warn.');
        self::assertNull(TheliaCMS::getConfigValue('generator_model', null), 'The model is chosen in the AI settings of the core, never read from a file.');
        self::assertNull(TheliaCMS::getConfigValue('generator_text_model', null));
        self::assertNull(TheliaCMS::getConfigValue('generator_effort', null), 'The effort is set per usage in the AI settings of the core, never read from a file.');
    }
}
