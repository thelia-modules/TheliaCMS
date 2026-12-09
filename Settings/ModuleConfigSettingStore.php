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

namespace TheliaCMS\Settings;

use OpenStudio\CmsBundle\Settings\SettingStore;
use Thelia\Model\ModuleConfigQuery;
use TheliaCMS\TheliaCMS;

/**
 * The settings of the product in `module_config`, scoped to the module: they
 * go away when it is uninstalled.
 *
 * Thelia keeps a value per locale; the module never names one, so a value is
 * written and read in the default locale of the row and serves every language.
 * Thelia also lets a sale unit give a setting a value of its own, read instead
 * of the national one while that unit is in scope: the module writes the
 * national value, and a site that gives the unit its own keeps reading it.
 */
final readonly class ModuleConfigSettingStore implements SettingStore
{
    public function get(string $name): ?string
    {
        return TheliaCMS::getConfigValue($name);
    }

    public function set(string $name, string $value): void
    {
        TheliaCMS::setConfigValue($name, $value);
    }

    public function delete(string $name): void
    {
        // Empties the memory of what was read, as a write does.
        ModuleConfigQuery::create()->deleteConfigValue((int) TheliaCMS::getModuleId(), $name);
    }
}
