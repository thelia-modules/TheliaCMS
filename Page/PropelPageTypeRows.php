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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Menu\Admin\UniqueViolation;
use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageType;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsPageTypeDefinition;
use TheliaCMS\Model\CmsPageTypeDefinitionI18nQuery;
use TheliaCMS\Model\CmsPageTypeDefinitionQuery;
use TheliaCMS\Model\Map\CmsPageTypeDefinitionI18nTableMap;

/**
 * The page types through the Propel models of `cms_page_type` and `cms_page_type_i18n`, which spell out four-byte
 * characters on the way in and read them back on the way out (EncodesSupplementaryCharacters). A read that passes
 * the models by (`select()`) decodes by itself.
 */
final readonly class PropelPageTypeRows implements PageTypeRows
{
    public function codes(): array
    {
        return array_values(array_map(
            static fn (mixed $code): string => (string) SupplementaryCharacters::fromNumericReferences((string) $code),
            CmsPageTypeDefinitionQuery::create()->orderByCode()->select(['Code'])->find()->getData(),
        ));
    }

    public function has(string $code): bool
    {
        return CmsPageTypeDefinitionQuery::create()->filterByCode($code)->exists();
    }

    public function type(string $code): ?StoredPageType
    {
        $row = CmsPageTypeDefinitionQuery::create()->filterByCode($code)->findOne();

        return null === $row ? null : $this->stored([$row])[0];
    }

    public function types(): array
    {
        return $this->stored(CmsPageTypeDefinitionQuery::create()->orderByCode()->find());
    }

    public function fieldsOf(string $code): ?string
    {
        /** @var mixed $json The column alone: `select()` gives the value, not a model. */
        $json = CmsPageTypeDefinitionQuery::create()
            ->filterByCode($code)
            ->select(['Fields'])
            ->findOne();

        return \is_string($json) ? SupplementaryCharacters::fromNumericReferences($json) : null;
    }

    public function add(string $code): ?int
    {
        $now = StoredTime::now();
        $type = (new CmsPageTypeDefinition())->setCode($code)->setCreatedAt($now)->setUpdatedAt($now);

        try {
            $type->save();
        } catch (\Throwable $throwable) {
            // No foreign key on this table: the index of the code is the only one that refuses, but it is read again.
            if (UniqueViolation::caused($throwable) && $this->has($code)) {
                return null;
            }

            throw $throwable;
        }

        return (int) $type->getId();
    }

    public function describe(string $code, string $locale, ?string $title, ?string $description, PageTypeDescription $values): int
    {
        $type = $this->foundOrNew($code)
            ->setBrief($values->brief)
            ->setBriefTone($values->briefTone)
            ->setBriefAudience($values->briefAudience)
            ->setInstructions($values->instructions);

        if (null !== $values->fields) {
            $type->setFields($values->fields);
        }

        $type->setUpdatedAt(StoredTime::now())
            ->setLocale($locale)
            ->setTitle($title)
            ->setDescription($description)
            ->save();

        return (int) $type->getId();
    }

    public function writeFields(string $code, ?string $fields): int
    {
        $type = $this->foundOrNew($code)->setFields($fields)->setUpdatedAt(StoredTime::now());
        $type->save();

        return (int) $type->getId();
    }

    public function writeAppliesTo(string $code, ?string $appliesTo): int
    {
        $type = $this->foundOrNew($code)->setAppliesTo($appliesTo)->setUpdatedAt(StoredTime::now());
        $type->save();

        return (int) $type->getId();
    }

    public function delete(string $code): void
    {
        // The texts go by the key of the database.
        CmsPageTypeDefinitionQuery::create()->filterByCode($code)->findOne()?->delete();
        CmsPageTypeDefinitionI18nTableMap::clearInstancePool();
    }

    private function foundOrNew(string $code): CmsPageTypeDefinition
    {
        $type = CmsPageTypeDefinitionQuery::create()->filterByCode($code)->findOne();

        if (null !== $type) {
            return $type;
        }

        $now = StoredTime::now();

        return (new CmsPageTypeDefinition())->setCode($code)->setCreatedAt($now);
    }

    /**
     * @param iterable<CmsPageTypeDefinition> $rows
     *
     * @return list<StoredPageType>
     */
    private function stored(iterable $rows): array
    {
        $rows = [...$rows];
        $titles = [];
        $descriptions = [];

        if ([] !== $rows) {
            $ids = array_map(static fn (CmsPageTypeDefinition $row): int => (int) $row->getId(), $rows);

            foreach (CmsPageTypeDefinitionI18nQuery::create()->filterById($ids, Criteria::IN)->orderByLocale()->find() as $translation) {
                $titles[(int) $translation->getId()][(string) $translation->getLocale()] = $translation->getTitle();
                $descriptions[(int) $translation->getId()][(string) $translation->getLocale()] = $translation->getDescription();
            }
        }

        return array_values(array_map(static function (CmsPageTypeDefinition $row) use ($titles, $descriptions): StoredPageType {
            $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
            $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

            return new StoredPageType(
                (int) $row->getId(),
                (string) $row->getCode(),
                $row->getBrief(),
                $row->getBriefTone(),
                $row->getBriefAudience(),
                $row->getInstructions(),
                $row->getFields(),
                $titles[(int) $row->getId()] ?? [],
                $descriptions[(int) $row->getId()] ?? [],
                \is_string($createdAt) ? StoredTime::read($createdAt) : null,
                \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
                $row->getAppliesTo(),
            );
        }, $rows));
    }
}
