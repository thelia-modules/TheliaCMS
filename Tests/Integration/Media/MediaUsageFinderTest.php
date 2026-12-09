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

use OpenStudio\CmsBundle\Media\Admin\CmsMediaWriter;
use OpenStudio\CmsBundle\Media\Admin\MediaUsageFinder;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use Propel\Runtime\Propel;
use TheliaCMS\Model\CmsComponent;
use TheliaCMS\Model\CmsItemContent;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * Where an image is used, read through the ports: the four columns of a page and of an item, the image of a page, the
 * templates of the components, and the pages in the order of their id.
 */
final class MediaUsageFinderTest extends AdminScreenTestCase
{
    private const string CLEAN = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>';

    private const array COLUMNS = ['draft_html', 'published_html', 'draft_document', 'published_document'];

    public function testEveryColumnOfAPageIsAUseOfTheImage(): void
    {
        $image = $this->image('column-page');
        $page = $this->createPage('Colonnes', published: false);
        $finder = $this->getService(MediaUsageFinder::class);

        foreach (self::COLUMNS as $column) {
            Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_content SET draft_html = NULL, published_html = NULL, draft_document = NULL, published_document = NULL WHERE page_id = ?')->execute([$page->getId()]);
            self::assertSame([], $finder->pagesUsing($image->id), 'No column holds it.');

            Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_content SET '.$column.' = ? WHERE page_id = ?')->execute([\sprintf('<img src="/image-library/%d/full/max/0/default.webp">', $image->id), $page->getId()]);

            self::assertSame([(int) $page->getId()], array_column($finder->pagesUsing($image->id), 'pageId'), $column);
            self::assertSame([$image->id => 1], $finder->countsFor([$image->id]), $column);
        }
    }

    public function testEveryColumnOfAnItemIsAUseOfTheImage(): void
    {
        $image = $this->image('column-item');
        $finder = $this->getService(MediaUsageFinder::class);
        $reference = \sprintf('<img src="/image-library/%d/full/max/0/default.webp">', $image->id);

        foreach (self::COLUMNS as $index => $column) {
            $row = (new CmsItemContent())->setItemType('product')->setItemId(987600 + $index)->setLocale($this->locale());
            $row->{'set'.str_replace('_', '', ucwords($column, '_'))}($reference)->save();

            self::assertCount($index + 1, $finder->itemsUsing($image->id), $column);
        }
    }

    public function testAFamilyTheCmsDoesNotKnowIsNoUse(): void
    {
        $image = $this->image('family-item');
        (new CmsItemContent())->setItemType('weird')->setItemId(987650)->setLocale($this->locale())->setDraftDocument(\sprintf('/image-library/%d/x', $image->id))->save();
        $finder = $this->getService(MediaUsageFinder::class);

        self::assertSame([], $finder->itemsUsing($image->id));
        self::assertSame(0, $finder->useCount($image->id));
    }

    public function testAComponentWithNoTemplateIsNoUseOfAnIconAndTheOneThatCitesItIs(): void
    {
        $icon = $this->image('nue');
        (new CmsComponent())->setCode('bare')->setLabel('bare')->setDescription('bare')->setStatus('draft')->save();
        (new CmsComponent())->setCode('cites')->setLabel('cites')->setDescription('cites')->setTemplate("{{ cms_icon('cms:nue') }}")->setStatus('draft')->save();
        $finder = $this->getService(MediaUsageFinder::class);

        self::assertSame(['cites'], $finder->componentsUsing($icon->id));
        self::assertSame(1, $finder->useCount($icon->id));
        self::assertSame([$icon->id => 1], $finder->countsFor([$icon->id]));
    }

    public function testThePagesUsingAnImageComeByPageIdWhateverHowTheyUseIt(): void
    {
        $image = $this->image('order');
        $byImage = $this->createPage('Par l\'image', published: false);
        $byContent = $this->createPage('Par le contenu', published: false);
        $byImage->setImageId($image->id)->save();
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_content SET draft_html = ? WHERE page_id = ?')->execute([\sprintf('/image-library/%d/x', $image->id), $byContent->getId()]);

        $usages = $this->getService(MediaUsageFinder::class)->pagesUsing($image->id);

        self::assertSame([(int) $byImage->getId(), (int) $byContent->getId()], array_column($usages, 'pageId'));
        self::assertSame([[], [$this->locale()]], array_column($usages, 'locales'), 'The image of a page names no language.');
    }

    private function image(string $name): MediaRecord
    {
        return $this->getService(CmsMediaWriter::class)->addPreparedSvg(self::CLEAN, $name.'.svg', $this->locale(), $name);
    }
}
