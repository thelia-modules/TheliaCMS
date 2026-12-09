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

namespace TheliaCMS\Content\Site;

use OpenStudio\CmsBundle\Content\Site\Storage\ComponentCodeTakenException;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentValues;
use OpenStudio\CmsBundle\Content\Site\Storage\StoredComponent;
use OpenStudio\CmsBundle\Menu\Admin\UniqueViolation;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsComponent;
use TheliaCMS\Model\CmsComponentQuery;

/**
 * The components in `cms_component`, through the Propel model of the module.
 */
final readonly class PropelComponentRows implements ComponentRows
{
    public function all(): array
    {
        return array_map($this->stored(...), iterator_to_array(CmsComponentQuery::create()->orderByCode()->find(), false));
    }

    public function withStatus(string $status): array
    {
        return array_map($this->stored(...), iterator_to_array(
            CmsComponentQuery::create()->filterByStatus($status)->orderByCode()->find(),
            false,
        ));
    }

    public function find(string $code): ?StoredComponent
    {
        $row = CmsComponentQuery::create()->findOneByCode($code);

        return null === $row ? null : $this->stored($row);
    }

    public function findById(int $id): ?StoredComponent
    {
        $row = CmsComponentQuery::create()->findPk($id);

        return null === $row ? null : $this->stored($row);
    }

    public function add(ComponentValues $values, ?int $author): int
    {
        $now = StoredTime::now();
        $row = $this->fill(new CmsComponent(), $values)->setCode($values->code)->setCreatedBy($author)->setUpdatedBy($author)->setCreatedAt($now)->setUpdatedAt($now);

        try {
            $row->save();
        } catch (\Throwable $throwable) {
            // A key to the ledger refuses with the same SQLSTATE as the unique index: the code tells which.
            if (UniqueViolation::caused($throwable) && null !== CmsComponentQuery::create()->findOneByCode($values->code)) {
                throw new ComponentCodeTakenException(\sprintf('A component already holds the code "%s".', $values->code), 0, $throwable);
            }

            throw $throwable;
        }

        return (int) $row->getId();
    }

    public function rewrite(string $code, ComponentValues $values, ?int $author): void
    {
        $row = CmsComponentQuery::create()->findOneByCode($code);

        if (null === $row) {
            return;
        }

        $this->fill($row, $values)->setUpdatedBy($author)->setUpdatedAt(StoredTime::now())->save();
    }

    public function setStatus(string $code, string $status, ?int $author): void
    {
        CmsComponentQuery::create()->findOneByCode($code)?->setStatus($status)->setUpdatedBy($author)->setUpdatedAt(StoredTime::now())->save();
    }

    public function remove(string $code): void
    {
        CmsComponentQuery::create()->filterByCode($code)->delete();
    }

    private function fill(CmsComponent $row, ComponentValues $values): CmsComponent
    {
        return $row
            ->setLabel($values->label)
            ->setDescription($values->description)
            ->setProps($values->props)
            ->setSample($values->sample)
            ->setTemplate($values->template)
            ->setCss($values->css)
            ->setProvenance($values->provenance)
            ->setStatus($values->status)
            ->setGenerationId($values->generationId);
    }

    private function stored(CmsComponent $row): StoredComponent
    {
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
        $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

        return new StoredComponent(
            (int) $row->getId(),
            (string) $row->getCode(),
            (string) $row->getLabel(),
            (string) $row->getDescription(),
            $row->getProps(),
            $row->getSample(),
            $row->getTemplate(),
            $row->getCss(),
            $row->getProvenance(),
            (string) $row->getStatus(),
            $row->getGenerationId(),
            $row->getCreatedBy(),
            $row->getUpdatedBy(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}
