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

use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SiteComponentTransferContract;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use TheliaCMS\Model\CmsPageGeneration;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The components the site made travel with its export, before the pages made
 * of them, and are checked again on the way in.
 */
final class SiteComponentImportTest extends CmsIntegrationTestCase
{
    use SiteComponentTransferContract;
    use TransfersATheliaSite;

    /**
     * Sabotage: in SiteComponentRepository::save(), keep the call the row has
     * when none is given: the version of the file keeps the mark of the call
     * it replaced.
     */
    public function testAComponentTheSiteHasDifferentlyIsKeptUnlessTheImportReplaces(): void
    {
        $repository = $this->getService(SiteComponentRepository::class);
        $repository->save((new SiteComponentValidator())->validate(PriceTable::component()), SiteComponentRepository::STATUS_READY);
        // The version in place came from a call of the generator.
        $call = (new CmsPageGeneration())->setTargetType('component')->setTargetId($repository->idOf('PriceTable'))->setLocale('fr_FR')->setKind('component_change');
        $call->save();
        $component = $repository->find('PriceTable');
        \assert(null !== $component);
        $repository->save($component, SiteComponentRepository::STATUS_READY, 'PriceTable', (int) $call->getId());
        $file = self::file([self::row(PriceTable::component(css: '.plan { color: var(--cms-color-text); }'))]);

        $kept = $this->getService(SiteImporter::class)->import($file, new ImportOptions());
        self::assertSame('', $repository->find('PriceTable')?->css);
        self::assertStringContainsString('the one of the site was kept', implode(' ', $kept->warnings()));

        $replaced = $this->getService(SiteImporter::class)->import($file, new ImportOptions(replace: true));
        self::assertSame(1, $replaced->replacedCounts()['components'] ?? 0);
        self::assertSame('.plan { color: var(--cms-color-text); }', $repository->find('PriceTable')?->css);
        self::assertNull($repository->generationOf('PriceTable'), 'The version of the file came from no call of this site: no version of the history is in place.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(SiteComponent $component): array
    {
        return ['code' => $component->code, 'label' => $component->label, 'description' => $component->description, 'props' => $component->props, 'sample' => $component->sample, 'template' => $component->template, 'css' => $component->css];
    }

    /**
     * @param list<array<string, mixed>> $components
     * @param list<array<string, mixed>> $pages
     */
    private static function file(array $components, array $pages = [], string $locale = 'fr_FR'): SiteDocument
    {
        return SiteDocument::fromArray([
            'format' => 'thelia-cms',
            'version' => 2,
            'module_version' => '2.0.0',
            'locales' => [$locale],
            'components' => $components,
            'pages' => $pages,
        ]);
    }
}
