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

namespace TheliaCMS\Tests\Integration\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaIntakeContract;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaLibraryContract;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaTagsContract;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Media\Library\TheliaMediaLibrary;
use TheliaCMS\Media\Library\TheliaMediaTags;
use TheliaLibrary\Model\LibraryImageQuery;
use TheliaLibrary\Model\LibraryItemImage;
use TheliaLibrary\Service\LibraryImageService;
use TheliaLibrary\Service\LibraryImageTagService;
use TheliaLibrary\TheliaLibrary;

/**
 * The media library of the port on TheliaLibrary: records read and written
 * through the library of the shop, its files in the directory it keeps them in.
 * The files go onto the disk, which no rollback takes back: the test removes
 * those it added.
 */
final class TheliaMediaLibraryTest extends IntegrationTestCase
{
    use MediaIntakeContract;
    use MediaLibraryContract;
    use MediaTagsContract;

    /** @var list<string> the files of the directory before the test */
    private array $filesBefore = [];

    private ?TheliaMediaLibrary $library = null;

    private ?TheliaMediaTags $tags = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesBefore = $this->storedFiles();
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->storedFiles(), $this->filesBefore) as $file) {
            unlink(TheliaLibrary::getImageDirectory().$file);
        }

        parent::tearDown();
    }

    public function testTheAddressOfARecordIsTheOneTheLibraryGives(): void
    {
        $images = $this->getService(LibraryImageService::class);
        $library = $this->library();

        $png = $library->store(MediaFiles::raster('png'), 'Picture', 'fr_FR');
        $svg = $library->store(MediaFiles::svg('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="1" height="1"/></svg>'), 'Drawing', 'fr_FR');
        $video = $library->store(MediaFiles::mp4(), 'Clip', 'fr_FR');

        foreach (['png' => $png, 'svg' => $svg, 'video' => $video] as $kind => $record) {
            $model = LibraryImageQuery::create()->findPk($record->id);

            self::assertNotNull($model, $kind);
            self::assertSame($images->getImagePublicUrl($model), MediaAddresses::of($record), $kind);
        }
    }

    public function testAnImageIsSearchedInTheLibraryOfTheShopAfterItsTextsAreWritten(): void
    {
        $library = $this->library();
        $record = $library->store(MediaFiles::raster('png'), 'Beach', 'fr_FR');

        $library->describe($record->id, 'fr_FR', new MediaTexts('Plage', 'Sable', null));

        $row = LibraryImageQuery::create()->findPk($record->id);
        self::assertNotNull($row);
        self::assertSame('Sable', $row->setLocale('fr_FR')->getAlt());
    }

    public function testAPictureStoredBeforeTheLibraryMeasuredItIsMeasuredWhenRead(): void
    {
        $library = $this->library();
        $stored = $library->store(MediaFiles::raster('png'), 'Old picture', 'fr_FR');
        $path = (string) $library->pathOf($stored);
        $size = getimagesize($path);
        self::assertNotFalse($size);

        Propel::getConnection('TheliaMain')
            ->prepare('UPDATE library_image SET width = NULL, height = NULL, file_size = NULL, mime_type = NULL WHERE id = :id')
            ->execute(['id' => $stored->id]);

        $read = $library->find($stored->id);

        self::assertNotNull($read);
        self::assertSame($size[0], $read->width);
        self::assertSame($size[1], $read->height);
        self::assertSame(filesize($path), $read->weight);
        self::assertSame($size['mime'], $read->mimeType);

        $row = Propel::getConnection('TheliaMain')->prepare('SELECT width, height, file_size, mime_type FROM library_image WHERE id = :id');
        $row->execute(['id' => $stored->id]);
        self::assertSame(
            ['width' => (string) $size[0], 'height' => (string) $size[1], 'file_size' => (string) filesize($path), 'mime_type' => $size['mime']],
            array_map('strval', $row->fetch(\PDO::FETCH_ASSOC)),
            'The measure is written, not only returned.',
        );
    }

    protected function library(): MediaLibrary
    {
        return $this->library ??= new TheliaMediaLibrary($this->getService(LibraryImageService::class));
    }

    protected function tags(): MediaTags
    {
        return $this->tags ??= new TheliaMediaTags($this->getService(LibraryImageTagService::class));
    }

    protected function inUse(int $record): void
    {
        (new LibraryItemImage())->setImageId($record)->setItemType('product')->setItemId(1)->setPosition(1)->save();
    }

    protected function aRecordToTag(): int
    {
        return $this->library()->store(MediaFiles::raster('png'), 'To tag', 'fr_FR')->id;
    }

    protected function storedFiles(): array
    {
        $directory = TheliaLibrary::getImageDirectory();

        return is_dir($directory) ? array_values(array_diff(scandir($directory) ?: [], ['.', '..'])) : [];
    }

    protected function recordCount(): int
    {
        return LibraryImageQuery::create()->count();
    }
}
