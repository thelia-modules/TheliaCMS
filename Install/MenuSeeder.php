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

namespace TheliaCMS\Install;

use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use Thelia\Model\LangQuery;
use TheliaCMS\Menu\PropelMenuRows;

/**
 * Creates the two menus every theme expects to find, empty.
 *
 * A theme calls `cms_menu('main')` unconditionally, so the codes have to exist
 * from the first activation. They are seeded without entries: what belongs in
 * the navigation of a site nobody has written yet is not for us to decide.
 *
 * Replayable: an existing code is left exactly as the site owner left it.
 *
 * Played at activation, where there is no container: it holds the Propel
 * storage itself, and reads the languages of the shop from the model.
 */
final readonly class MenuSeeder
{
    /**
     * @var array<string, array<string, string>>
     */
    private const array MENUS = [
        'main' => ['en_US' => 'Main menu', 'fr_FR' => 'Menu principal'],
        'footer' => ['en_US' => 'Footer menu', 'fr_FR' => 'Menu du pied de page'],
    ];

    public function __construct(
        private MenuRows $menus = new PropelMenuRows(),
    ) {
    }

    public function seed(): void
    {
        $locales = array_map(
            static fn ($lang): string => (string) $lang->getLocale(),
            iterator_to_array(LangQuery::create()->filterByActive(1)->find(), false)
        );

        foreach (self::MENUS as $code => $titles) {
            if (null !== $this->menus->menuOf($code, StoredMenu::SHARED)) {
                continue;
            }

            $this->menus->addMenu($code, StoredMenu::SHARED, true, array_combine($locales, array_map(
                static fn (string $locale): string => $titles[$locale] ?? $titles['en_US'],
                $locales,
            )));
        }
    }
}
