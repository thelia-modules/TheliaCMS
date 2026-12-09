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

use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * What is Thelia's own in the media screens: the language of a link written before the screens named it by its locale
 * (`edit_language_id`) is still read, and the catalogue items that use an image are named and linked (the case lives in
 * `ItemContentScreenTest`, which owns the content editor).
 */
final class MediaScreenHostTest extends AdminScreenTestCase
{
    public function testALinkWrittenBeforeTheScreensMovedStillNamesTheLanguageByItsId(): void
    {
        $other = LangQuery::create()->filterByLocale(Lang::getDefaultLanguage()->getLocale(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);
        $image = (new LibraryImage())->setFileName('legacy-link.jpg')->setWidth(800)->setHeight(600)->setDecorative(1);
        $image->setLocale($this->locale())->setTitle('Legacy link');
        $image->save();
        $this->getService(CmsMediaLibrary::class)->tag((int) $image->getId());

        $sheet = $this->screen(\sprintf('/admin/cms/media/%d?edit_language_id=%d', $image->getId(), $other->getId()));

        self::assertSame($other->getLocale(), $sheet->filter('[data-testid="cms-media-descriptions"] a[aria-current]')->attr('data-locale'), 'The language of the old link is the one edited.');
        self::assertStringContainsString('edit_locale='.$other->getLocale(), (string) $this->screen('/admin/cms/media?edit_language_id='.$other->getId())->filter('[data-testid="cms-media-upload-form"]')->attr('action'));
    }

    public function testThePageFormOffersTheUploadFieldAndThePickerWhereTheMediaScreensAreServed(): void
    {
        $screen = $this->screen('/admin/cms/pages/new');

        self::assertSame(1, $screen->filter('input[type="file"][name*="imageUpload"]')->count());
        self::assertGreaterThan(0, $screen->filter('[data-cms-image-picker="/admin/cms/media/picker"]')->count());
    }
}
