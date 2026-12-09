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

use OpenStudio\CmsBundle\Media\Library\MediaTag;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use Propel\Runtime\Propel;
use TheliaLibrary\Model\LibraryImageTagQuery;
use TheliaLibrary\Model\LibraryTag;
use TheliaLibrary\Service\LibraryImageTagService;

/**
 * The tags of the media library of the port on TheliaLibrary: `library_tag`
 * with its titles per language, and `library_image_tag` for the links.
 */
final readonly class TheliaMediaTags implements MediaTags
{
    private const string LIKE_ESCAPE = '!';

    public function __construct(private LibraryImageTagService $links)
    {
    }

    public function create(array $titles, ?string $colour = null): int
    {
        $tag = new LibraryTag();
        $tag->setColorCode($colour);

        foreach ($titles as $locale => $title) {
            $tag->setLocale((string) $locale);
            $tag->setTitle($title);
        }

        $tag->save();

        return (int) $tag->getId();
    }

    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $list = implode(',', array_map('intval', $ids));
        $connection = Propel::getConnection('TheliaMain');

        $titles = [];

        foreach ($connection->query(\sprintf('SELECT id, locale, title FROM library_tag_i18n WHERE id IN (%s) AND title IS NOT NULL', $list))->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $titles[(int) $row['id']][(string) $row['locale']] = (string) $row['title'];
        }

        $found = [];

        foreach ($connection->query(\sprintf('SELECT id, color_code FROM library_tag WHERE id IN (%s)', $list))->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $id = (int) $row['id'];
            $found[$id] = new MediaTag($id, $titles[$id] ?? [], $row['color_code']);
        }

        $tags = [];

        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $tags[$id] = $found[$id];
            }
        }

        return $tags;
    }

    public function titled(string $title): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT DISTINCT id FROM library_tag_i18n WHERE LOWER(title) = LOWER(:title) ORDER BY id');
        $statement->execute(['title' => $title]);

        return array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function titledLike(string $text): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare("SELECT DISTINCT id FROM library_tag_i18n WHERE title LIKE :text ESCAPE '!' ORDER BY id");
        $statement->execute(['text' => '%'.str_replace([self::LIKE_ESCAPE, '%', '_'], [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_'], $text).'%']);

        return array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function link(int $record, int $tag): void
    {
        $this->links->associateImage((string) $record, (string) $tag);
    }

    public function unlink(int $record, int $tag): int
    {
        return (int) LibraryImageTagQuery::create()->filterByImageId($record)->filterByTagId($tag)->delete();
    }

    public function tagsOf(array $records): array
    {
        if ([] === $records) {
            return [];
        }

        $rows = Propel::getConnection('TheliaMain')
            ->query(\sprintf('SELECT DISTINCT image_id, tag_id FROM library_image_tag WHERE image_id IN (%s) ORDER BY image_id, tag_id', implode(',', array_map('intval', $records))))
            ->fetchAll(\PDO::FETCH_NUM);
        $tags = [];

        foreach ($rows as [$record, $tag]) {
            $tags[(int) $record][] = (int) $tag;
        }

        return $tags;
    }

    public function recordsTagged(int $tag): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT DISTINCT image_id FROM library_image_tag WHERE tag_id = :tag ORDER BY image_id');
        $statement->execute(['tag' => $tag]);

        return array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }
}
