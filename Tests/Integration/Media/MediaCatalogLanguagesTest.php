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

use OpenStudio\CmsBundle\Media\Admin\MediaCatalog;
use OpenStudio\CmsBundle\Media\Admin\MediaUsageFinder;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Video\VideoConversions;
use OpenStudio\CmsBundle\Tests\Support\Mp4Videos;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\Model\LibraryImage;
use TheliaLibrary\Service\LibraryImageService;

/**
 * Where an image stands in each language: the languages of the sheet are the
 * active ones of the shop, by position, as the screen has always listed them.
 */
final class MediaCatalogLanguagesTest extends CmsIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();
    }

    protected function tearDown(): void
    {
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();

        parent::tearDown();
    }

    public function testTheLanguagesAreTheActiveOnesInTheOrderOfTheirPositionAndNotOfTheirId(): void
    {
        $this->arrange(['fr_FR' => 30, 'en_US' => 10, 'it_IT' => 20, 'es_ES' => 40], inactive: ['es_ES']);
        $image = $this->image();

        $locales = array_column($this->catalog()->descriptionsOf($image), 'locale');

        self::assertSame(['en_US', 'it_IT', 'fr_FR'], $locales, 'Active languages by position; the inactive one is not listed.');
        self::assertSame($this->theOrderTheScreenHadBefore(), $locales, 'The same order as the query the catalog read before the languages port.');
    }

    public function testEachLanguageSaysWhereTheImageStandsInIt(): void
    {
        $this->arrange(['fr_FR' => 10, 'en_US' => 20, 'it_IT' => 30], inactive: []);
        $image = $this->image(alt: ['en_US' => 'A chair']);

        $states = [];

        foreach ($this->catalog()->descriptionsOf($image) as $description) {
            $states[$description['locale']] = $description['state'];
            self::assertSame(strtoupper((string) LangQuery::create()->findOneByLocale($description['locale'])?->getCode()), $description['code']);
        }

        self::assertSame('missing', $states['fr_FR']);
        self::assertSame('described', $states['en_US']);
        self::assertSame('missing', $states['it_IT']);
    }

    public function testAVideoIsDescribedInNoLanguage(): void
    {
        $this->arrange(['fr_FR' => 10, 'en_US' => 20], inactive: []);
        $upload = Mp4Videos::small();
        $video = $this->getService(LibraryImageService::class)->createImage($upload, $upload->getClientOriginalName(), 'en_US');
        $record = $this->getService(MediaLibrary::class)->find((int) $video->getId());
        self::assertNotNull($record);
        self::assertTrue($record->isVideo());

        try {
            self::assertSame([], $this->catalog()->descriptionsOf($record), 'A video carries no description: its sheet lists no language.');
        } finally {
            $this->getService(LibraryImageService::class)->deleteImage((int) $video->getId());
        }
    }

    /**
     * @param array<string, int> $positions
     * @param list<string>       $inactive
     */
    private function arrange(array $positions, array $inactive): void
    {
        foreach ($positions as $locale => $position) {
            $lang = LangQuery::create()->findOneByLocale($locale);

            if (!$lang instanceof Lang) {
                $lang = (new Lang())->setLocale($locale)->setCode(substr($locale, 0, 2))->setTitle($locale)->setDateFormat('Y-m-d')->setTimeFormat('H:i:s')->setDatetimeFormat('Y-m-d H:i:s')->setDecimalSeparator('.')->setThousandsSeparator(' ')->setDecimals('2');
            }

            $lang->setPosition($position)->setActive(\in_array($locale, $inactive, true) ? 0 : 1)->save();
        }

        Lang::resetActiveLangsCache();
    }

    /** @return list<string> */
    private function theOrderTheScreenHadBefore(): array
    {
        $locales = [];

        foreach (LangQuery::create()->filterByActive(true)->orderByPosition()->find() as $language) {
            $locales[] = (string) $language->getLocale();
        }

        return $locales;
    }

    /**
     * @param array<string, string> $alt
     */
    private function image(array $alt = []): \OpenStudio\CmsBundle\Media\Library\MediaRecord
    {
        $image = new LibraryImage();
        $image->setFileName('catalog-'.bin2hex(random_bytes(4)).'.jpg')->setMimeType('image/jpeg')->setWidth(800)->setHeight(600);
        $image->save();

        foreach ($alt as $locale => $text) {
            $image->setLocale($locale)->setAlt($text);
        }

        $image->save();
        $record = $this->getService(MediaLibrary::class)->find((int) $image->getId());
        self::assertNotNull($record);

        return $record;
    }

    private function catalog(): MediaCatalog
    {
        return new MediaCatalog(
            $this->getService(TheliaLanguages::class),
            $this->getService(CmsMediaLibrary::class),
            $this->getService(MediaUsageFinder::class),
            $this->getService(IconNames::class),
            $this->getService(VideoConversions::class),
        );
    }
}
