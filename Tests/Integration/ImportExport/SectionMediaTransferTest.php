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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use TheliaCMS\ImportExport\SiteExporter;
use TheliaCMS\ImportExport\SiteImporter;
use TheliaCMS\Model\CmsComponentQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * An image chosen in a section is in its document by its id, not by its
 * address: it leaves with the file, and comes in as the one of this site.
 */
final class SectionMediaTransferTest extends CmsIntegrationTestCase
{
    /** What an id of this site becomes in a file another site wrote. */
    private const int ELSEWHERE = 5000;

    public function testTheFileNamesTheImagesASectionHoldsByTheirId(): void
    {
        [$cover, $card, $sample] = $this->siteWithAGallery();

        $file = $this->getService(SiteExporter::class)->export();
        $names = array_column($file['media'], 'file_name', 'id');

        self::assertSame('section-cover.jpg', $names[$cover] ?? null);
        self::assertSame('section-card.jpg', $names[$card] ?? null, 'The one of a row too.');
        self::assertSame('section-sample.jpg', $names[$sample] ?? null, 'And the one the sample of a component shows.');
    }

    public function testASectionShowsTheImagesOfThisSiteOnceImported(): void
    {
        [$cover, $card, $sample] = $this->siteWithAGallery();
        $file = $this->fileOfAnotherSite();

        $report = $this->importOnAnEmptySite($file);

        self::assertSame([], $report->warnings());
        self::assertSame([$cover, 'Une', $card], $this->shownByTheImportedSection());
        self::assertSame($sample, $this->getService(SiteComponentRepository::class)->find('Gallery')?->sample['cover']);
    }

    public function testAnImageThisSiteDoesNotHaveIsTakenOutAndThePageKeepsItsDocument(): void
    {
        [, $card] = $this->siteWithAGallery();
        $file = $this->fileOfAnotherSite();
        $file['media'] = array_values(array_filter($file['media'], static fn (array $media): bool => 'section-cover.jpg' !== $media['file_name']));

        $report = $this->importOnAnEmptySite($file);

        self::assertSame([null, 'Une', $card], $this->shownByTheImportedSection(), 'The component asks for a cover, and the rest of the page is kept all the same.');
        self::assertStringContainsString('page "Galerie" in '.$this->locale().' shows 1 image(s) or video(s) this site does not have', implode("\n", $report->warnings()));
    }

    /**
     * @return array{int, int, int} the ids of the cover, of the card and of the sample
     */
    private function siteWithAGallery(): array
    {
        $ids = array_map($this->image(...), ['section-cover.jpg', 'section-card.jpg', 'section-sample.jpg']);
        $this->getService(SiteComponentRepository::class)->save((new SiteComponentValidator())->validate(new SiteComponent(
            'Gallery',
            'Gallery',
            'A cover and cards, each with a picture.',
            [
                ['name' => 'cover', 'type' => 'image', 'label' => 'Cover', 'required' => true],
                ['name' => 'cards', 'type' => 'items', 'label' => 'Cards', 'min' => 0, 'max' => 4, 'items' => [
                    ['name' => 'label', 'type' => 'text', 'label' => 'Label', 'max' => 60],
                    ['name' => 'image', 'type' => 'image', 'label' => 'Picture'],
                ]],
            ],
            ['cover' => $ids[2], 'cards' => [['label' => 'One', 'image' => null]]],
            '<section>{% for card in props.cards %}<h3>{{ card.label }}</h3>{% endfor %}</section>',
        )), SiteComponentRepository::STATUS_READY);

        $page = $this->createPage('Galerie', published: false);
        $this->writer()->saveContent((int) $page->getId(), $this->locale(), new Document([
            new Section('gallery', 'Site:Gallery', ['cover' => $ids[0], 'cards' => [['label' => 'Une', 'image' => $ids[1]]]]),
        ]));

        return $ids;
    }

    private function image(string $fileName): int
    {
        $image = (new LibraryImage())->setLocale($this->locale())->setFileName($fileName)->setTitle($fileName);
        $image->save();

        return (int) $image->getId();
    }

    /**
     * The export of this site, as a site where every image has another id would have written it.
     *
     * @return array<string, mixed>
     */
    private function fileOfAnotherSite(): array
    {
        $file = json_decode(json_encode($this->getService(SiteExporter::class)->export(), \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

        foreach ($file['media'] as $index => $media) {
            $file['media'][$index]['id'] = $media['id'] + self::ELSEWHERE;
        }

        foreach ($file['components'] as $index => $component) {
            $file['components'][$index]['sample']['cover'] += self::ELSEWHERE;
        }

        foreach ($file['pages'] as $index => $page) {
            foreach ($page['contents'] as $locale => $content) {
                $document = Document::fromJson($content['draft_document']);
                $section = $document?->section('gallery');

                if (null === $document || null === $section) {
                    continue;
                }

                $props = $section->props;
                $props['cover'] += self::ELSEWHERE;
                $props['cards'][0]['image'] += self::ELSEWHERE;
                $file['pages'][$index]['contents'][$locale]['draft_document'] = $document->withSection($section->withProps($props))->toJson();
            }
        }

        return $file;
    }

    /**
     * @param array<string, mixed> $file
     */
    private function importOnAnEmptySite(array $file): ImportReport
    {
        foreach (['cms_page_search', 'cms_page_revision', 'cms_page_content', 'cms_page_i18n', 'cms_page'] as $table) {
            $this->getPropelConnection()->exec('DELETE FROM '.$table);
        }

        $this->getPropelConnection()->exec("DELETE FROM rewriting_url WHERE view = 'cmspage'");
        CmsComponentQuery::create()->filterByCode('Gallery')->delete();

        return $this->getService(SiteImporter::class)->import(SiteDocument::fromArray($file), new ImportOptions());
    }

    /**
     * @return array{?int, string, ?int} the cover, then the label and the image of the card
     */
    private function shownByTheImportedSection(): array
    {
        $json = $this->getPropelConnection()->query("SELECT draft_document FROM cms_page_content WHERE draft_document LIKE '%Site:Gallery%'")->fetchColumn();

        $props = (Document::fromJson(\is_string($json) ? $json : null)?->section('gallery') ?? self::fail('The page keeps its document.'))->props;

        return [$props['cover'], $props['cards'][0]['label'], $props['cards'][0]['image']];
    }
}
