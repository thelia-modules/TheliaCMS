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

use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\PropelItemTemplateRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The page template of a catalogue item, and what a template applies to, through the file of a site.
 */
final class ItemTemplateRoundTripTest extends CmsIntegrationTestCase
{
    private const string TYPE = 'round-trip-recipe';

    /** An item that follows a template and holds no document travels too, and so does a template that is only opened to a shop. */
    public function testTheTemplateOfAnItemAndWhatItAppliesToComeBack(): void
    {
        $id = $this->product('TEMPLATE-TRIP-A');
        $this->typeWriter()->applyTo(self::TYPE, PageTypeTargets::fromArray(['product']));
        $this->templates()->assign('product', $id, self::TYPE);

        $file = $this->getService(SiteExporter::class)->export();
        $entry = $this->entryOf($file, 'TEMPLATE-TRIP-A');
        self::assertSame([self::TYPE, []], [$entry['template'], $entry['contents']]);

        $this->templates()->removeOfItem('product', $id);
        $this->typeWriter()->delete(self::TYPE);

        $report = $this->import(['page_types' => $file['page_types'], 'catalogue_contents' => [$entry]] + $file);

        self::assertSame(self::TYPE, $this->templates()->pageTypeOf('product', $id));
        self::assertSame(['product'], $this->types()->details(self::TYPE)->targets()->toArray());
        self::assertSame(1, $report->createdCounts()['catalogue templates'] ?? null);
        self::assertArrayNotHasKey('catalogue contents', $report->createdCounts(), 'It has no document: none is counted.');
    }

    public function testTheTemplateTravelsWithTheDocumentOfTheItem(): void
    {
        $id = $this->product('TEMPLATE-TRIP-B');
        $this->typeWriter()->add(self::TYPE);

        $report = $this->import($this->file('TEMPLATE-TRIP-B', self::TYPE, [$this->locale() => ['draft_document' => Document::richText('<p>x</p>')->toJson(), 'draft_html' => '<p>x</p>']]));

        self::assertSame(self::TYPE, $this->templates()->pageTypeOf('product', $id));
        self::assertSame(1, $report->createdCounts()['catalogue contents'] ?? null);

        $entry = $this->entryOf($this->getService(SiteExporter::class)->export(), 'TEMPLATE-TRIP-B');
        self::assertSame(self::TYPE, $entry['template']);
        self::assertArrayHasKey($this->locale(), $entry['contents']);
    }

    public function testATemplateAlreadyFollowedIsKeptUnlessTheImportReplaces(): void
    {
        $id = $this->product('TEMPLATE-TRIP-C');
        $this->typeWriter()->add(self::TYPE);
        $this->typeWriter()->add('round-trip-other');
        $this->templates()->assign('product', $id, 'round-trip-other');

        $kept = $this->import($this->file('TEMPLATE-TRIP-C', self::TYPE));

        self::assertSame('round-trip-other', $this->templates()->pageTypeOf('product', $id));
        self::assertSame(1, $kept->skippedCounts()['catalogue templates'] ?? null);

        $replaced = $this->import($this->file('TEMPLATE-TRIP-C', self::TYPE), new ImportOptions(replace: true));

        self::assertSame(self::TYPE, $this->templates()->pageTypeOf('product', $id));
        self::assertSame(1, $replaced->replacedCounts()['catalogue templates'] ?? null);

        $this->import($this->file('TEMPLATE-TRIP-C', null), new ImportOptions(replace: true));

        self::assertSame(self::TYPE, $this->templates()->pageTypeOf('product', $id), 'A file that names no template takes none away.');
    }

    public function testTheValuesOfTheFieldsComeBackDraftAndOnlineInEveryLanguage(): void
    {
        $id = $this->product('TEMPLATE-TRIP-E');
        $this->typeWriter()->add(self::TYPE);
        $this->templates()->assign('product', $id, self::TYPE);
        $french = new StoredItemFields('{"serves":4}', '{"tip":"Chaud"}', '{"serves":2.0}', '{"tip":"Froid"}');
        $english = new StoredItemFields('{"serves":4}', '{"tip":"Hot"}', '{"serves":2.0}', null);
        $this->templates()->overwriteFields('product', $id, 'fr_FR', $french);
        $this->templates()->overwriteFields('product', $id, 'en_US', $english);

        $entry = $this->entryOf($this->getService(SiteExporter::class)->export(), 'TEMPLATE-TRIP-E');
        // As the file is read back: through JSON.
        $entry = json_decode(json_encode($entry, \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
        $this->templates()->removeOfItem('product', $id);
        $file = ['catalogue_contents' => [$entry]] + $this->file('TEMPLATE-TRIP-E', self::TYPE);

        $this->import($file);

        self::assertEquals($french, $this->templates()->fieldsOf('product', $id, 'fr_FR'));
        self::assertEquals($english, $this->templates()->fieldsOf('product', $id, 'en_US'));

        $this->templates()->overwriteFields('product', $id, 'fr_FR', $mine = new StoredItemFields('{"serves":9}', null, null, null));
        $this->import($file);
        self::assertEquals($mine, $this->templates()->fieldsOf('product', $id, 'fr_FR'), 'Kept with the template, unless the import replaces.');

        unset($file['catalogue_contents'][0]['fields']);
        $this->import($file, new ImportOptions(replace: true));
        self::assertEquals($mine, $this->templates()->fieldsOf('product', $id, 'fr_FR'), 'A file that says nothing of the values changes none.');

        $file['catalogue_contents'][0]['fields'] = $entry['fields'];
        $this->import($file, new ImportOptions(replace: true));
        self::assertEquals($french, $this->templates()->fieldsOf('product', $id, 'fr_FR'));
    }

    public function testValuesSharedByTheLanguagesTravelAlone(): void
    {
        $id = $this->product('TEMPLATE-TRIP-F');
        $this->typeWriter()->add(self::TYPE);
        $this->templates()->assign('product', $id, self::TYPE);
        $this->templates()->overwriteFields('product', $id, 'fr_FR', $shared = new StoredItemFields('{"serves":4}'));
        $entry = $this->entryOf($this->getService(SiteExporter::class)->export(), 'TEMPLATE-TRIP-F');
        $this->templates()->removeOfItem('product', $id);

        $this->import(['catalogue_contents' => [$entry]] + $this->file('TEMPLATE-TRIP-F', self::TYPE));

        self::assertEquals($shared, $this->templates()->fieldsOf('product', $id, 'fr_FR'));
        self::assertSame([], $this->templates()->fieldLocales('product', $id));
    }

    public function testATemplateThisSiteDoesNotHaveIsLeftOutAndSaid(): void
    {
        $id = $this->product('TEMPLATE-TRIP-D');

        foreach (['round-trip-unknown', 'default', '../etc', ['a']] as $template) {
            $report = $this->import($this->file('TEMPLATE-TRIP-D', $template));

            self::assertNull($this->templates()->pageTypeOf('product', $id));
            self::assertStringContainsString('page template', implode(' ', $report->warnings()));
            self::assertStringContainsString('TEMPLATE-TRIP-D', implode(' ', $report->warnings()));
        }
    }

    public function testATemplateDescribedOnThisSiteKeepsWhatItAppliesToAndTheReportSaysSo(): void
    {
        $this->typeWriter()->describe(self::TYPE, $this->locale(), 'Recette', null, null, instructions: 'Court.');
        $type = ['code' => self::TYPE, 'instructions' => 'Long.', 'applies_to' => ['product']];

        $report = $this->import(['page_types' => [$type]] + $this->file('NONE', null));

        self::assertTrue($this->types()->details(self::TYPE)->targets()->isPagesOnly());
        self::assertStringContainsString('does not apply to the same contents', implode(' ', $report->warnings()));

        $this->typeWriter()->applyTo(self::TYPE, PageTypeTargets::fromArray(['category']));
        unset($type['applies_to']);
        $older = $this->import(['page_types' => [$type]] + $this->file('NONE', null));

        self::assertStringNotContainsString('does not apply to the same contents', implode(' ', $older->warnings()), 'A file written before the choice existed says nothing of it.');
    }

    /**
     * @param array<string, mixed> $contents
     *
     * @return array<string, mixed>
     */
    private function file(string $reference, mixed $template, array $contents = []): array
    {
        return [
            'format' => 'thelia-cms',
            'version' => 5,
            'module_version' => '3.3.0',
            'locales' => [$this->locale()],
            'catalogue_contents' => [['type' => 'product', 'key' => ['reference' => $reference, 'urls' => []], 'template' => $template, 'contents' => $contents]],
        ];
    }

    /**
     * @param array<string, mixed> $file
     *
     * @return array<string, mixed>
     */
    private function entryOf(array $file, string $reference): array
    {
        $entries = array_values(array_filter($file['catalogue_contents'], static fn (array $entry): bool => $reference === ($entry['key']['reference'] ?? null)));
        self::assertCount(1, $entries);

        return $entries[0];
    }

    /**
     * @param array<string, mixed> $file
     */
    private function import(array $file, ImportOptions $options = new ImportOptions()): ImportReport
    {
        return $this->getService(SiteImporter::class)->import(SiteDocument::fromArray($file), $options);
    }

    private function product(string $reference): int
    {
        $factory = new FixtureFactory($this->getPropelConnection());

        return (int) $factory->product($factory->category(), $factory->taxRule(), $factory->currency(), ['ref' => $reference])->getId();
    }

    private function templates(): PropelItemTemplateRows
    {
        return new PropelItemTemplateRows();
    }

    private function types(): PageTypeRepository
    {
        return $this->getService(PageTypeRepository::class);
    }

    private function typeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }
}
