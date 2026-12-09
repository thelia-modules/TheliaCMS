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

namespace TheliaCMS\Http\Admin;

use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

/**
 * `cms_admin_form_themes`: the form themes of the screens, the ones the Thelia back office offers its own forms
 * (its Twig global `bo_form_themes`, which `TheliaAdminFormThemesTest` holds equal to this list).
 */
final class TheliaAdminFormThemes extends AbstractExtension implements GlobalsInterface
{
    /** @var list<string> */
    public const array THEMES = ['bootstrap_5_layout.html.twig', '@BackOfficeDefaultTwigForm/bo_form_theme.html.twig'];

    public function getGlobals(): array
    {
        return ['cms_admin_form_themes' => self::THEMES];
    }
}
