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

namespace TheliaCMS\Menu;

use OpenStudio\CmsBundle\Menu\Admin\UniqueViolation;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuLocaleTakenException;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsMenu;
use TheliaCMS\Model\CmsMenuI18nQuery;
use TheliaCMS\Model\CmsMenuItem;
use TheliaCMS\Model\CmsMenuItemI18nQuery;
use TheliaCMS\Model\CmsMenuItemQuery;
use TheliaCMS\Model\CmsMenuQuery;
use TheliaCMS\Model\Map\CmsMenuI18nTableMap;
use TheliaCMS\Model\Map\CmsMenuItemTableMap;
use TheliaCMS\Model\Map\CmsMenuTableMap;

/**
 * The menus in the tables of the module, through Propel: the models spell out
 * four-byte characters on the way in and read them back on the way out
 * (EncodesSupplementaryCharacters), so the core never sees the stored form.
 * Every write goes through a model, which is what guards the texts.
 */
final readonly class PropelMenuRows implements MenuRows
{
    public function menu(int $menuId): ?StoredMenu
    {
        $row = CmsMenuQuery::create()->findPk($menuId);

        return null === $row ? null : $this->menus([$row])[0];
    }

    public function menuOf(string $code, string $menuLocale): ?StoredMenu
    {
        $row = CmsMenuQuery::findForLocale($code, $menuLocale);

        return null === $row ? null : $this->menus([$row])[0];
    }

    public function servedMenu(string $code, string $locale): ?StoredMenu
    {
        $row = CmsMenuQuery::findServed($code, $locale);

        return null === $row ? null : $this->menus([$row])[0];
    }

    public function sharedMenus(): array
    {
        return $this->menus(CmsMenuQuery::create()->filterByShared()->orderByCode()->find());
    }

    public function allMenus(): array
    {
        return $this->menus(CmsMenuQuery::create()->orderByMenuLocale()->orderById()->find());
    }

    public function detachedLocales(string $code): array
    {
        return array_values(array_map(
            'strval',
            CmsMenuQuery::create()
                ->filterByCode($code)
                ->filterByMenuLocale(StoredMenu::SHARED, Criteria::NOT_EQUAL)
                ->orderByMenuLocale()
                ->select(['MenuLocale'])
                ->find()
                ->toArray(),
        ));
    }

    public function codeTaken(string $code): bool
    {
        return CmsMenuQuery::create()->filterByCode($code)->exists();
    }

    public function existingIds(array $menuIds): array
    {
        if ([] === $menuIds) {
            return [];
        }

        return array_map(intval(...), CmsMenuQuery::create()->filterById($menuIds, Criteria::IN)->orderById()->select('Id')->find()->toArray());
    }

    public function addMenu(string $code, string $menuLocale, bool $visible, array $titles = []): int
    {
        $now = StoredTime::now();
        $menu = (new CmsMenu())
            ->setCode($code)
            ->setMenuLocale($menuLocale)
            ->setVisible($visible ? 1 : 0)
            ->setCreatedAt($now)
            ->setUpdatedAt($now);

        foreach ($titles as $locale => $title) {
            $menu->setLocale((string) $locale)->setTitle($title);
        }

        $this->save($menu, $code, $menuLocale);

        return (int) $menu->getId();
    }

    public function changeMenu(int $menuId, string $code, bool $visible, array $titles): void
    {
        $menu = CmsMenuQuery::create()->findPk($menuId);

        if (null === $menu) {
            return;
        }

        $menu->setCode($code)->setVisible($visible ? 1 : 0)->setUpdatedAt(StoredTime::now());

        foreach ($titles as $locale => $title) {
            $menu->setLocale((string) $locale)->setTitle($title);
        }

        $this->save($menu, $code, (string) $menu->getMenuLocale());
    }

    public function renameDetached(string $from, string $to): void
    {
        $now = StoredTime::now();

        foreach (CmsMenuQuery::create()->filterByCode($from)->filterByMenuLocale(StoredMenu::SHARED, Criteria::NOT_EQUAL)->find() as $menu) {
            $this->save($menu->setCode($to)->setUpdatedAt($now), $to, (string) $menu->getMenuLocale());
        }
    }

    public function deleteMenu(int $menuId): void
    {
        // The entries and the texts go by the keys of the database.
        CmsMenuQuery::create()->findPk($menuId)?->delete();
        CmsMenuItemTableMap::clearInstancePool();
    }

    public function deleteDetached(string $code): void
    {
        foreach (CmsMenuQuery::create()->filterByCode($code)->filterByMenuLocale(StoredMenu::SHARED, Criteria::NOT_EQUAL)->find() as $menu) {
            $menu->delete();
        }

        CmsMenuItemTableMap::clearInstancePool();
    }

    public function entries(int $menuId): array
    {
        return $this->entriesOf(CmsMenuItemQuery::create()->filterByMenuId($menuId)->orderByPosition()->orderById()->find());
    }

    public function entry(int $menuId, int $entryId): ?StoredMenuEntry
    {
        $row = CmsMenuItemQuery::create()->filterByMenuId($menuId)->filterById($entryId)->findOne();

        return null === $row ? null : $this->entriesOf([$row])[0];
    }

    public function entryCount(int $menuId): int
    {
        return CmsMenuItemQuery::create()->filterByMenuId($menuId)->count();
    }

    public function linksTo(string $targetType, ?array $targetIds = null): bool
    {
        if ([] === $targetIds) {
            return false;
        }

        $query = CmsMenuItemQuery::create()->filterByTargetType($targetType);

        if (null !== $targetIds) {
            $query->filterByTargetId($targetIds, Criteria::IN);
        }

        return $query->exists();
    }

    public function addEntry(int $menuId, MenuEntryValues $values, array $labels = []): int
    {
        $now = StoredTime::now();
        $entry = $this->fill((new CmsMenuItem())->setMenuId($menuId), $values)->setCreatedAt($now)->setUpdatedAt($now);

        foreach ($labels as $locale => $label) {
            $entry->setLocale((string) $locale)->setLabel($label);
        }

        $entry->save();

        return (int) $entry->getId();
    }

    public function changeEntry(int $entryId, MenuEntryValues $values): void
    {
        $entry = CmsMenuItemQuery::create()->findPk($entryId);

        if (null === $entry) {
            return;
        }

        $this->fill($entry, $values)->setUpdatedAt(StoredTime::now())->save();
    }

    public function labelEntry(int $entryId, string $locale, ?string $label): void
    {
        CmsMenuItemQuery::create()->findPk($entryId)?->setLocale($locale)->setLabel($label)->save();
    }

    public function fileUnder(int $entryId, int $parent): void
    {
        CmsMenuItemQuery::create()->findPk($entryId)?->setParent($parent)->setUpdatedAt(StoredTime::now())->save();
    }

    public function setPositions(int $menuId, array $positions): void
    {
        if ([] === $positions) {
            return;
        }

        $now = StoredTime::now();

        foreach (CmsMenuItemQuery::create()->filterByMenuId($menuId)->filterById(array_keys($positions), Criteria::IN)->find() as $entry) {
            $position = $positions[(int) $entry->getId()];

            if ($position !== (int) $entry->getPosition()) {
                $entry->setPosition($position)->setUpdatedAt($now)->save();
            }
        }
    }

    public function deleteEntries(int $menuId, array $entryIds): void
    {
        if ([] === $entryIds) {
            return;
        }

        CmsMenuItemQuery::create()->filterByMenuId($menuId)->filterById($entryIds, Criteria::IN)->delete();
    }

    public function clearEntries(int $menuId): void
    {
        CmsMenuItemQuery::create()->filterByMenuId($menuId)->delete();
    }

    public function deleteEntriesPointingAt(string $targetType, int $targetId): int
    {
        $entryIds = array_map(intval(...), CmsMenuItemQuery::create()
            ->filterByTargetType($targetType)
            ->filterByTargetId($targetId)
            ->orderById()
            ->select(['Id'])
            ->find()
            ->toArray());

        $now = StoredTime::now();

        foreach ($entryIds as $entryId) {
            // Read again: the entry above this one may have been deleted since, its children lifted onto this one's parent.
            CmsMenuItemTableMap::clearInstancePool();
            $entry = CmsMenuItemQuery::create()->findPk($entryId);

            if (null === $entry) {
                continue;
            }

            CmsMenuItemQuery::create()->filterByParent($entryId)->update(['Parent' => $entry->getParent(), 'UpdatedAt' => $now]);
            $entry->delete();
        }

        CmsMenuItemTableMap::clearInstancePool();

        return \count($entryIds);
    }

    private function fill(CmsMenuItem $entry, MenuEntryValues $values): CmsMenuItem
    {
        return $entry
            ->setParent($values->parent)
            ->setPosition($values->position)
            ->setTargetType($values->targetType)
            ->setTargetId($values->targetId)
            ->setUrl($values->url)
            ->setOpenNewTab($values->openNewTab ? 1 : 0)
            ->setVisible($values->visible ? 1 : 0);
    }

    /**
     * @throws MenuLocaleTakenException
     */
    private function save(CmsMenu $menu, string $code, string $menuLocale): void
    {
        try {
            $menu->save();
        } catch (\Throwable $throwable) {
            // The pooled instances hold what was refused: a later read of the request must see the table.
            CmsMenuTableMap::clearInstancePool();
            CmsMenuI18nTableMap::clearInstancePool();
            if (UniqueViolation::caused($throwable)) {
                throw new MenuLocaleTakenException(\sprintf('A menu already holds the code "%s" in the language "%s".', $code, '' === $menuLocale ? 'shared' : $menuLocale), 0, $throwable);
            }

            throw $throwable;
        }
    }

    /**
     * @param iterable<CmsMenu> $rows
     *
     * @return list<StoredMenu>
     */
    private function menus(iterable $rows): array
    {
        $rows = [...$rows];
        $titles = [];

        if ([] !== $rows) {
            $ids = array_map(static fn (CmsMenu $row): int => (int) $row->getId(), $rows);

            foreach (CmsMenuI18nQuery::create()->filterById($ids, Criteria::IN)->orderByLocale()->find() as $translation) {
                $titles[(int) $translation->getId()][(string) $translation->getLocale()] = $translation->getTitle();
            }
        }

        return array_map(static function (CmsMenu $row) use ($titles): StoredMenu {
            $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
            $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

            return new StoredMenu(
                (int) $row->getId(),
                (string) $row->getCode(),
                (string) $row->getMenuLocale(),
                1 === (int) $row->getVisible(),
                $titles[(int) $row->getId()] ?? [],
                \is_string($createdAt) ? StoredTime::read($createdAt) : null,
                \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
            );
        }, $rows);
    }

    /**
     * @param iterable<CmsMenuItem> $rows
     *
     * @return list<StoredMenuEntry>
     */
    private function entriesOf(iterable $rows): array
    {
        $rows = [...$rows];
        $labels = [];

        if ([] !== $rows) {
            $ids = array_map(static fn (CmsMenuItem $row): int => (int) $row->getId(), $rows);

            foreach (CmsMenuItemI18nQuery::create()->filterById($ids, Criteria::IN)->orderByLocale()->find() as $translation) {
                $labels[(int) $translation->getId()][(string) $translation->getLocale()] = $translation->getLabel();
            }
        }

        return array_map(static function (CmsMenuItem $row) use ($labels): StoredMenuEntry {
            $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
            $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);
            $targetId = $row->getTargetId();

            return new StoredMenuEntry(
                (int) $row->getId(),
                (int) $row->getMenuId(),
                (int) $row->getParent(),
                (int) $row->getPosition(),
                (string) $row->getTargetType(),
                null === $targetId ? null : (int) $targetId,
                $row->getUrl(),
                1 === (int) $row->getOpenNewTab(),
                1 === (int) $row->getVisible(),
                $labels[(int) $row->getId()] ?? [],
                \is_string($createdAt) ? StoredTime::read($createdAt) : null,
                \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
            );
        }, $rows);
    }
}
