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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Page\Admin\PageContentRow;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use PHPUnit\Framework\TestCase;

/** What the shared writer reads of a content row: the snapshot of the stored row, and the header of the page. */
final class PageContentRowTest extends TestCase
{
    private InMemoryPageRows $pages;

    private InMemoryPageContentRows $contents;

    protected function setUp(): void
    {
        $this->pages = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($this->pages);
    }

    public function testAContentThatFollowsASourceNeedsItsLanguageAndItsFingerprint(): void
    {
        $page = $this->pages->store();

        foreach ([
            ['en_US', 'fingerprint', ['locale' => 'en_US', 'fingerprint' => 'fingerprint']],
            ['', 'fingerprint', null],
            ['en_US', '', null],
            [null, null, null],
        ] as $key => [$locale, $fingerprint, $expected]) {
            $this->contents->store($page, 'l'.$key, ['translated_from' => $locale, 'source_fingerprint' => $fingerprint]);

            self::assertSame($expected, $this->row($page, 'l'.$key)->followedSource(), 'Case '.$key);
        }
    }

    public function testARowNeverSavedIsNewAndAtVersionZero(): void
    {
        $page = $this->pages->store();
        $row = $this->row($page, 'fr_FR');

        self::assertTrue($row->isNew());
        self::assertSame(0, $row->draftVersion());
        self::assertFalse($row->isOnline());
        self::assertNull($row->draftDocument());
        self::assertNull($row->followedSource());
    }

    public function testASavedRowReadsWhatTheTableHolds(): void
    {
        $page = $this->pages->store();
        $this->contents->store($page, 'fr_FR', [
            'draft_document' => 'd', 'draft_provenance' => 'dp', 'published_document' => 'p', 'published_html' => '<p>p</p>',
            'published_at' => '2026-03-04 10:20:30', 'draft_updated_by' => 9, 'draft_version' => 4, 'updated_at' => '2026-03-04 11:00:00',
        ]);
        $row = $this->row($page, 'fr_FR');

        self::assertFalse($row->isNew());
        self::assertSame(['d', 'dp', 'p', '<p>p</p>', 9, 4], [$row->draftDocument(), $row->draftProvenance(), $row->publishedDocument(), $row->publishedHtml(), $row->draftAuthor(), $row->draftVersion()]);
        self::assertTrue($row->isOnline());
        self::assertSame('2026-03-04 11:00:00', $row->updatedAt()?->format('Y-m-d H:i:s'));
    }

    public function testTheHeaderIsTheOneOfThePageInTheLanguage(): void
    {
        $page = $this->pages->store();
        $this->pages->storeTexts($page, 'fr_FR', ['title' => 'Titre', 'chapo' => 'Résumé', 'description' => 'Description', 'og_title' => 'OT', 'og_description' => 'OD']);
        $this->pages->storeTexts($page, 'en_US', ['title' => 'Title']);

        self::assertSame(['title' => 'Titre', 'chapo' => 'Résumé', 'description' => 'Description', 'og_title' => 'OT', 'og_description' => 'OD'], $this->row($page, 'fr_FR')->headerWords());
        self::assertSame(['title' => 'Title', 'chapo' => null, 'description' => null, 'og_title' => null, 'og_description' => null], $this->row($page, 'en_US')->headerWords());
        self::assertSame(['title' => null, 'chapo' => null, 'description' => null, 'og_title' => null, 'og_description' => null], $this->row($page, 'de_DE')->headerWords());
    }

    private function row(int $page, string $locale): PageContentRow
    {
        return new PageContentRow($page, $locale, $this->contents->find($page, $locale), $this->contents, $this->pages);
    }
}
