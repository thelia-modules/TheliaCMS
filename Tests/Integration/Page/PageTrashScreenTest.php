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

use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Model\Lang;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The bin of the pages as the screen shows it: the title of the page, the day it was deleted, how long it is kept and
 * whether it comes back on its own. The template reads the stored row of the page (the object of the port) and its
 * title: Twig is not checked by the analyser, so every accessor of `pages/trash.html.twig` is proved here.
 */
final class PageTrashScreenTest extends AdminScreenTestCase
{
    public function testEachRowShowsTheTitleTheDayOfTheDeletionTheTimeLeftAndWhetherItComesBack(): void
    {
        // Not the default: a screen that counted from a retention of its own would show 27 days left, not 37.
        $this->getService(ModuleConfigSettingStore::class)->set(CmsSettings::TRASH_RETENTION_DAYS, '40');
        $retention = $this->getService(CmsSettings::class)->trashRetentionDays();
        self::assertSame(40, $retention);

        $parent = $this->createPage('Bin screen parent');
        $child = $this->createPage('Bin screen child');
        $this->getPropelConnection()->exec(\sprintf('UPDATE cms_page SET parent = %d WHERE id = %d', $parent->getId(), $child->getId()));
        $lone = $this->createPage('Bin screen lone');
        $untitled = $this->createPage('Bin screen untitled');
        $soon = $this->createPage('Bin screen soon');
        $overdue = $this->createPage('Bin screen overdue');
        $this->binner()->moveToTrash((int) $soon->getId());
        $this->binner()->moveToTrash((int) $overdue->getId());
        $this->binner()->moveToTrash((int) $parent->getId());
        $this->binner()->moveToTrash((int) $lone->getId());
        $this->binner()->moveToTrash((int) $untitled->getId());

        $deleted = new \DateTimeImmutable('-3 days');
        $connection = $this->getPropelConnection();
        $connection->exec(\sprintf("UPDATE cms_page SET deleted_at = '%s' WHERE id = %d", $deleted->format('Y-m-d H:i:s'), $lone->getId()));
        $connection->exec(\sprintf("UPDATE cms_page SET deleted_at = '%s' WHERE id = %d", (new \DateTimeImmutable(\sprintf('-%d days', $retention - 5)))->format('Y-m-d H:i:s'), $soon->getId()));
        $connection->exec(\sprintf("UPDATE cms_page SET deleted_at = '%s' WHERE id = %d", (new \DateTimeImmutable(\sprintf('-%d days', $retention + 10)))->format('Y-m-d H:i:s'), $overdue->getId()));
        $connection->exec(\sprintf("UPDATE cms_page_i18n SET title = '' WHERE id = %d", $untitled->getId()));

        $screen = $this->screen('/admin/cms/pages/trash?edit_language_id='.Lang::getDefaultLanguage()->getId());
        $rows = $this->rowsOf($screen);

        self::assertSame(
            [$deleted->format('d/m/Y H:i'), (string) ($retention - 3)],
            [$rows['Bin screen lone']['cells'][1], preg_replace('/\D/', '', $rows['Bin screen lone']['cells'][2])],
            'The day of the deletion, and the days left of the retention.',
        );
        self::assertSame(['text-muted', 'text-warning-emphasis', 'text-danger-emphasis'], [
            $this->colorOf($screen, 'Bin screen lone'),
            $this->colorOf($screen, 'Bin screen soon'),
            $this->colorOf($screen, 'Bin screen overdue'),
        ], 'The time left is muted, a warning in the last week, and urgent when the next clean-up takes the page.');
        self::assertSame(1, $rows['Bin screen lone']['restore']->count(), 'A page binned alone comes back by its own button.');
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d/restore', $lone->getId()), (string) $rows['Bin screen lone']['restore']->attr('action'));
        self::assertSame(0, $rows['Bin screen child']['restore']->count(), 'A page binned with its parent comes back with it.');
        self::assertSame(1, $rows['Bin screen parent']['restore']->count());
        self::assertArrayHasKey('#'.$untitled->getId(), $rows, 'A page with no title is named by its number.');
        self::assertSame(
            (string) $this->getService(CmsPageAdminRepository::class)->countInTrash(),
            trim($screen->filter('.badge.bg-secondary')->first()->text()),
            'The badge counts the whole bin.',
        );
        self::assertSame(
            ['live' => (string) $this->getService(CmsPageAdminRepository::class)->countLive()],
            ['live' => trim($screen->filter('[data-testid="cms-trash-back"] .badge')->text())],
            'The way back says how many pages are on the site.',
        );
    }

    public function testASearchKeepsTheTitlesThatHoldItAndSaysHowManyOfTheBinItFound(): void
    {
        foreach (['Bin search tarte', 'Bin search gâteau', 'Bin search tartelette'] as $title) {
            $this->binner()->moveToTrash((int) $this->createPage($title)->getId());
        }

        $language = Lang::getDefaultLanguage()->getId();
        $rows = $this->rowsOf($this->screen('/admin/cms/pages/trash?'.http_build_query(['edit_language_id' => $language, 'q' => 'Bin search tart'])));
        self::assertSame(['Bin search tarte', 'Bin search tartelette'], $this->sorted(array_keys($rows)));

        $screen = $this->screen('/admin/cms/pages/trash?'.http_build_query(['edit_language_id' => $language, 'q' => 'bin search TARTE']));
        self::assertSame(['Bin search tarte', 'Bin search tartelette'], $this->sorted(array_keys($this->rowsOf($screen))), 'No case.');
        self::assertSame(1, $screen->filter('[data-testid="cms-trash-result-count"]')->count(), 'The count of the matches is shown when something is searched.');
        self::assertSame(
            '2'.$this->getService(CmsPageAdminRepository::class)->countInTrash(),
            preg_replace('/\D/', '', $screen->filter('[data-testid="cms-trash-result-count"]')->text()),
            'It says how many of the whole bin match, not of the site.',
        );

        $none = $this->screen('/admin/cms/pages/trash?'.http_build_query(['edit_language_id' => $language, 'q' => 'zzz nothing of that name']));
        self::assertSame([], array_keys($this->rowsOf($none)));
        self::assertSame(0, $none->filter('table')->count(), 'No table when nothing matches.');
    }

    private function colorOf(Crawler $screen, string $title): string
    {
        foreach ($screen->filter('tbody tr') as $row) {
            $row = new Crawler($row);

            if (trim($row->filter('td')->first()->text()) === $title) {
                $span = $row->filter('td')->eq(2)->filter('span');

                return explode(' ', (string) $span->attr('class'))[0];
            }
        }

        self::fail('No row for '.$title);
    }

    private function binner(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    /**
     * @return array<string, array{cells: list<string>, restore: Crawler}> by the title shown
     */
    private function rowsOf(Crawler $screen): array
    {
        $rows = [];

        foreach ($screen->filter('tbody tr') as $row) {
            $row = new Crawler($row);
            $cells = $row->filter('td')->each(static fn (Crawler $cell): string => trim((string) preg_replace('/\s+/', ' ', $cell->text())));
            $rows[$cells[0]] = ['cells' => $cells, 'restore' => $row->filter('form[action*="/restore"]')];
        }

        return $rows;
    }

    /**
     * @param list<string|int> $titles
     *
     * @return list<string>
     */
    private function sorted(array $titles): array
    {
        $titles = array_map(strval(...), $titles);
        sort($titles);

        return $titles;
    }
}
