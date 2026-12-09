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

namespace TheliaCMS\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaNotFoundException;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgException;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgReason;
use OpenStudio\CmsBundle\Media\Library\UnsupportedMediaException;
use OpenStudio\CmsBundle\Media\MediaOrder;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\File\File;
use TheliaLibrary\Exception\UnreadableSvgException as LibraryUnreadableSvgException;
use TheliaLibrary\Exception\UnsupportedLibraryImageException;
use TheliaLibrary\Model\LibraryImage;
use TheliaLibrary\Model\LibraryImageQuery;
use TheliaLibrary\Service\LibraryImageService;
use TheliaLibrary\TheliaLibrary;

/**
 * The media library of the port on TheliaLibrary: intake, replacement and
 * deletion go through its image service, which reads the type of a file from
 * its content and cleans a drawing; the texts are written on the Propel model
 * and the records read back from `library_image` and `library_image_i18n`. A record
 * of a picture stored before the library measured them is measured when read.
 */
final readonly class TheliaMediaLibrary implements MediaLibrary
{
    private const string LIKE_ESCAPE = '!';

    public function __construct(private LibraryImageService $images)
    {
    }

    public function store(File $file, ?string $title, string $locale): MediaRecord
    {
        try {
            $image = $this->images->createImage($file, $title, $locale);
        } catch (LibraryUnreadableSvgException $exception) {
            throw new UnreadableSvgException(UnreadableSvgReason::from($exception->reason->value), $exception);
        } catch (UnsupportedLibraryImageException $exception) {
            throw new UnsupportedMediaException($exception->getMessage(), 0, $exception);
        }

        return $this->recordOf((int) $image->getId());
    }

    public function replace(int $id, File $file, string $locale): MediaRecord
    {
        if (!LibraryImageQuery::create()->filterById($id)->exists()) {
            throw new MediaNotFoundException($id);
        }

        try {
            $image = $this->images->updateImage($id, $file, null, $locale);
        } catch (LibraryUnreadableSvgException $exception) {
            throw new UnreadableSvgException(UnreadableSvgReason::from($exception->reason->value), $exception);
        } catch (UnsupportedLibraryImageException $exception) {
            throw new UnsupportedMediaException($exception->getMessage(), 0, $exception);
        }

        // The library reads the dimensions of a picture and leaves those of the
        // former file in place when the new one is a video, which has none.
        if ($image->isVideo() && (null !== $image->getWidth() || null !== $image->getHeight())) {
            $image->setWidth(null);
            $image->setHeight(null);
            $image->save();
        }

        return $this->recordOf($id);
    }

    public function describe(int $id, string $locale, MediaTexts $texts): void
    {
        $image = $this->model($id);

        $image->setLocale($locale);
        $image->setTitle($texts->title);
        $image->setAlt($texts->alt);
        $image->setCaption($texts->caption);
        $image->save();
    }

    public function markDecorative(int $id, bool $decorative): void
    {
        $image = $this->model($id);

        $image->setDecorative($decorative ? 1 : 0);
        $image->save();
    }

    public function delete(int $id): bool
    {
        return $this->images->deleteImage($id);
    }

    public function find(int $id): ?MediaRecord
    {
        return $this->findMany([$id])[$id] ?? null;
    }

    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        // One statement whatever the number of records: a row per language, or one with no text.
        $rows = Propel::getConnection('TheliaMain')->query(\sprintf(
            'SELECT li.id, li.file_name, li.mime_type, li.width, li.height, li.file_size, li.decorative, t.locale, t.title, t.alt, t.caption
             FROM library_image li LEFT JOIN library_image_i18n t ON t.id = li.id
             WHERE li.id IN (%s)',
            $this->integers($ids),
        ))->fetchAll(\PDO::FETCH_ASSOC);

        $columns = [];
        $texts = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $columns[$id] = $row;

            if (null !== $row['locale'] && (null !== $row['title'] || null !== $row['alt'] || null !== $row['caption'])) {
                $texts[$id][(string) $row['locale']] = new MediaTexts($row['title'], $row['alt'], $row['caption']);
            }
        }

        $found = [];

        foreach ($columns as $id => $row) {
            $found[$id] = $this->measured(new MediaRecord(
                $id,
                $row['file_name'],
                $row['mime_type'],
                null === $row['width'] ? null : (int) $row['width'],
                null === $row['height'] ? null : (int) $row['height'],
                null === $row['file_size'] ? null : (int) $row['file_size'],
                1 === (int) $row['decorative'],
                $texts[$id] ?? [],
            ));
        }

        $records = [];

        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $records[$id] = $found[$id];
            }
        }

        return $records;
    }

    public function findByFileName(string $fileName): ?MediaRecord
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT id FROM library_image WHERE BINARY file_name = BINARY :name LIMIT 1');
        $statement->execute(['name' => $fileName]);
        $id = $statement->fetchColumn();

        return false === $id ? null : $this->find((int) $id);
    }

    public function pathOf(MediaRecord $record): ?string
    {
        return null === $record->fileName ? null : TheliaLibrary::getImageDirectory().$record->fileName;
    }

    public function matching(array $ids, MediaCriteria $criteria): array
    {
        if ([] === $ids) {
            return [];
        }

        $conditions = [];
        $values = [];
        $videos = $this->videoTypes();

        if (null !== $criteria->video) {
            $conditions[] = $criteria->video ? \sprintf('li.mime_type IN (%s)', $videos) : \sprintf('(li.mime_type IS NULL OR li.mime_type NOT IN (%s))', $videos);
        }

        if (null !== $criteria->decorative) {
            $conditions[] = $criteria->decorative ? 'li.decorative = 1' : 'li.decorative = 0';
        }

        if (null !== $criteria->text) {
            $conditions[] = 'EXISTS (SELECT 1 FROM library_image_i18n t WHERE t.id = li.id AND (t.title LIKE :titleText ESCAPE \'!\' OR t.alt LIKE :altText ESCAPE \'!\' OR t.caption LIKE :captionText ESCAPE \'!\'))';
            $pattern = '%'.$this->escapedForLike($criteria->text).'%';
            $values += ['titleText' => $pattern, 'altText' => $pattern, 'captionText' => $pattern];
        }

        if (null !== $criteria->undescribedIn) {
            $conditions[] = \sprintf("li.decorative = 0 AND (li.mime_type IS NULL OR li.mime_type NOT IN (%s)) AND NOT EXISTS (SELECT 1 FROM library_image_i18n d WHERE d.id = li.id AND d.locale = :undescribedLocale AND TRIM(COALESCE(d.alt, '')) <> '')", $videos);
            $values['undescribedLocale'] = $criteria->undescribedIn;
        }

        $statement = Propel::getConnection('TheliaMain')->prepare(\sprintf(
            'SELECT li.id FROM library_image li WHERE li.id IN (%s)%s',
            $this->integers($ids),
            array_reduce($conditions, static fn (string $sql, string $condition): string => $sql.' AND '.$condition, ''),
        ));
        $statement->execute($values);
        $kept = array_flip(array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN)));

        return array_values(array_filter(array_unique($ids), static fn (int $id): bool => isset($kept[$id])));
    }

    public function ordered(array $ids, MediaOrder $order, string $locale, string $fallbackLocale, int $offset, int $limit): array
    {
        if ([] === $ids || $limit <= 0) {
            return [];
        }

        $orderBy = match ($order) {
            MediaOrder::Newest => 'li.id DESC',
            MediaOrder::Oldest => 'li.id ASC',
            MediaOrder::Weight => 'li.file_size DESC, li.id DESC',
            MediaOrder::Title => "COALESCE(NULLIF(TRIM(edited.title), ''), NULLIF(TRIM(fallback.title), ''), li.file_name) ASC, li.id ASC",
        };

        $statement = Propel::getConnection('TheliaMain')->prepare(\sprintf(
            'SELECT li.id FROM library_image li
             LEFT JOIN library_image_i18n edited ON edited.id = li.id AND edited.locale = :locale
             LEFT JOIN library_image_i18n fallback ON fallback.id = li.id AND fallback.locale = :fallback
             WHERE li.id IN (%s) ORDER BY %s LIMIT %d OFFSET %d',
            $this->integers($ids),
            $orderBy,
            $limit,
            max(0, $offset),
        ));
        $statement->execute(['locale' => $locale, 'fallback' => $fallbackLocale]);

        return array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Reads the size of a picture the library has not measured, and records it.
     *
     * Uploads have carried their dimensions since TheliaLibrary 1.4.0; pictures
     * stored before that have none, and a `<picture>` without width and height
     * makes the page shift as it loads. Measuring once on the way past saves a
     * migration command for what is a handful of files. A video has no
     * dimensions to read, and a file that cannot be read is left as it is.
     */
    private function measured(MediaRecord $record): MediaRecord
    {
        if (null === $record->fileName || $record->isVideo() || (null !== $record->width && null !== $record->height)) {
            return $record;
        }

        $path = $this->pathOf($record);
        $dimensions = null === $path ? false : @getimagesize($path);

        if (false === $dimensions) {
            return $record;
        }

        $weight = filesize((string) $path) ?: null;
        $mimeType = $dimensions['mime'];

        Propel::getConnection('TheliaMain')
            ->prepare('UPDATE library_image SET width = :width, height = :height, file_size = :weight, mime_type = :mime WHERE id = :id')
            ->execute(['width' => $dimensions[0], 'height' => $dimensions[1], 'weight' => $weight, 'mime' => $mimeType, 'id' => $record->id]);

        return new MediaRecord($record->id, $record->fileName, $mimeType, $dimensions[0], $dimensions[1], $weight, $record->decorative, $record->texts);
    }

    private function recordOf(int $id): MediaRecord
    {
        return $this->find($id) ?? throw new MediaNotFoundException($id);
    }

    private function model(int $id): LibraryImage
    {
        return LibraryImageQuery::create()->findPk($id) ?? throw new MediaNotFoundException($id);
    }

    /**
     * @param list<int> $ids
     */
    private function integers(array $ids): string
    {
        return implode(',', array_map('intval', $ids));
    }

    private function videoTypes(): string
    {
        return implode(',', array_map(static fn (string $type): string => "'".$type."'", MediaRecord::VIDEO_TYPES));
    }

    private function escapedForLike(string $text): string
    {
        return str_replace([self::LIKE_ESCAPE, '%', '_'], [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_'], $text);
    }
}
