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

namespace TheliaCMS\Skill;

use OpenStudio\CmsBundle\Menu\Admin\UniqueViolation;
use OpenStudio\CmsBundle\Skill\Storage\SkillCodeTakenException;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Skill\Storage\SkillValues;
use OpenStudio\CmsBundle\Skill\Storage\StoredSkill;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsSkill;
use TheliaCMS\Model\CmsSkillQuery;

/**
 * The skills in `cms_skill`, through the Propel model of the module.
 */
final readonly class PropelSkillRows implements SkillRows
{
    public function all(): array
    {
        return array_map($this->stored(...), iterator_to_array(CmsSkillQuery::create()->orderByPosition()->orderByCode()->find(), false));
    }

    public function find(string $code): ?StoredSkill
    {
        $row = CmsSkillQuery::create()->findOneByCode($code);

        return null === $row ? null : $this->stored($row);
    }

    public function add(SkillValues $values): int
    {
        $now = StoredTime::now();
        $row = (new CmsSkill())
            ->setCode($values->code)
            ->setName($values->name)
            ->setDescription($values->description)
            ->setBody($values->body)
            ->setShippedBody($values->shippedBody)
            ->setOrigin($values->origin)
            ->setPosition($values->position)
            ->setEnabled($values->enabled ? 1 : 0)
            ->setAlways($values->always ? 1 : 0)
            ->setCreatedAt($now)
            ->setUpdatedAt($now);

        try {
            $row->save();
        } catch (\Throwable $throwable) {
            if (UniqueViolation::caused($throwable)) {
                throw new SkillCodeTakenException(\sprintf('A skill already holds the code "%s".', $values->code), 0, $throwable);
            }

            throw $throwable;
        }

        return (int) $row->getId();
    }

    public function write(string $code, string $body, bool $enabled, ?int $position, ?int $author): void
    {
        $row = CmsSkillQuery::create()->findOneByCode($code);

        if (null === $row) {
            return;
        }

        $row->setBody($body)->setEnabled($enabled ? 1 : 0)->setUpdatedBy($author);

        if (null !== $position) {
            $row->setPosition($position);
        }

        $row->setUpdatedAt(StoredTime::now())->save();
    }

    public function setBody(string $code, ?string $body, ?int $author): void
    {
        CmsSkillQuery::create()->findOneByCode($code)?->setBody($body)->setUpdatedBy($author)->setUpdatedAt(StoredTime::now())->save();
    }

    public function moveTo(string $code, int $position): void
    {
        CmsSkillQuery::create()->findOneByCode($code)?->setPosition($position)->setUpdatedAt(StoredTime::now())->save();
    }

    public function reship(string $code, string $name, ?string $description, string $shippedBody, bool $always, bool $replaceBody): void
    {
        $row = CmsSkillQuery::create()->findOneByCode($code);

        if (null === $row) {
            return;
        }

        $row->setName($name)->setDescription($description)->setShippedBody($shippedBody)->setAlways($always ? 1 : 0);

        if ($replaceBody) {
            $row->setBody($shippedBody);
        }

        $row->setUpdatedAt(StoredTime::now())->save();
    }

    private function stored(CmsSkill $row): StoredSkill
    {
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
        $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

        return new StoredSkill(
            (int) $row->getId(),
            (string) $row->getCode(),
            (string) $row->getName(),
            $row->getDescription(),
            $row->getBody(),
            $row->getShippedBody(),
            (string) $row->getOrigin(),
            (int) $row->getPosition(),
            1 === (int) $row->getEnabled(),
            1 === (int) $row->getAlways(),
            $row->getUpdatedBy(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}
