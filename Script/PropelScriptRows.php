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

namespace TheliaCMS\Script;

use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Script\Storage\StoredScript;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsScript;
use TheliaCMS\Model\CmsScriptQuery;

/**
 * The snippets in `cms_script`, through the Propel model of the module.
 */
final readonly class PropelScriptRows implements ScriptRows
{
    public function all(): array
    {
        return array_map($this->stored(...), iterator_to_array(CmsScriptQuery::create()->orderById()->find(), false));
    }

    public function activeIn(string $placement): array
    {
        return array_map($this->stored(...), iterator_to_array(
            CmsScriptQuery::create()->filterByActive(1)->filterByPlacement($placement)->orderById()->find(),
            false,
        ));
    }

    public function find(int $id): ?StoredScript
    {
        $row = CmsScriptQuery::create()->findPk($id);

        return null === $row ? null : $this->stored($row);
    }

    public function add(ScriptValues $values, ?int $author): int
    {
        $now = StoredTime::now();
        $row = $this->fill(new CmsScript(), $values)->setCreatedBy($author)->setUpdatedBy($author)->setCreatedAt($now)->setUpdatedAt($now);
        $row->save();

        return (int) $row->getId();
    }

    public function change(int $id, ScriptValues $values, ?int $author): void
    {
        $row = CmsScriptQuery::create()->findPk($id);

        if (null === $row) {
            return;
        }

        $this->fill($row, $values)->setUpdatedBy($author)->setUpdatedAt(StoredTime::now())->save();
    }

    public function remove(int $id): void
    {
        CmsScriptQuery::create()->filterById($id)->delete();
    }

    private function fill(CmsScript $row, ScriptValues $values): CmsScript
    {
        return $row
            ->setTitle($values->title)
            ->setPlacement($values->placement)
            ->setConsentCategory($values->consentCategory)
            ->setActive($values->active ? 1 : 0)
            ->setContent($values->content)
            ->setNote($values->note);
    }

    private function stored(CmsScript $row): StoredScript
    {
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
        $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

        return new StoredScript(
            (int) $row->getId(),
            (string) $row->getTitle(),
            (string) $row->getPlacement(),
            $row->getConsentCategory(),
            1 === (int) $row->getActive(),
            $row->getContent(),
            $row->getNote(),
            $row->getCreatedBy(),
            $row->getUpdatedBy(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}
