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

namespace TheliaCMS\Tests\Integration\Media;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * The sheet of an image names the pages using it: the title in the language of the screen, a link to the page, the
 * languages it is used in, and the page shown by its id when it has no title in that language.
 */
final class MediaPageUsageScreenTest extends AdminScreenTestCase
{
    public function testTheSheetOfAnImageNamesTheTitleOfEachPageUsingItAndTheLanguagesItIsUsedIn(): void
    {
        $image = new LibraryImage();
        $image->setDecorative(1);
        $image->setLocale($this->locale())->setFileName('page-usage-screen.jpg')->setTitle('page-usage-screen.jpg');
        $image->save();
        $imageId = (int) $image->getId();
        $this->getService(CmsMediaLibrary::class)->tag($imageId);
        $reference = \sprintf('<img src="/image-library/%d/full/max/0/default.webp" alt="">', $imageId);
        $inContent = $this->createPage('Page de contenu');
        $this->cite($inContent, $reference);
        $byImage = $this->createPage('Page à image');
        $byImage->setImageId($imageId)->save();
        $untitled = $this->createPage('Sans titre');
        $this->cite($untitled, $reference);
        $untitled->setLocale($this->locale())->setTitle('')->save();

        $screen = $this->screen(\sprintf('/admin/cms/media/%d', $imageId));
        $links = $screen->filter('a[href*="/admin/cms/pages/"]');
        $texts = $links->each(static fn ($link): string => trim($link->text()));

        self::assertContains('Page de contenu', $texts);
        self::assertContains('Page à image', $texts);
        self::assertContains('#'.$untitled->getId(), $texts, 'A page with no title in the language is shown by its id.');
        self::assertCount(3, $texts);

        $row = $links->reduce(static fn ($link): bool => 'Page de contenu' === trim($link->text()))->first();
        self::assertStringContainsString((string) $inContent->getId(), (string) $row->attr('href'));
        self::assertStringContainsString($this->locale(), $row->closest('li')->filter('.text-muted')->text(), 'The languages it is used in.');
    }

    private function cite(CmsPage $page, string $html): void
    {
        $this->getService(CmsPageWriter::class)->saveContent((int) $page->getId(), $this->locale(), Document::richText($html));
    }
}
