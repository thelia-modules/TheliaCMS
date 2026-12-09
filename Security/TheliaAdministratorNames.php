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

namespace TheliaCMS\Security;

use OpenStudio\CmsBundle\Security\AdministratorNames;
use Thelia\Model\AdminQuery;

/**
 * The names of the administrators of the shop: the first and last name, else the login.
 */
final readonly class TheliaAdministratorNames implements AdministratorNames
{
    public function displayName(?int $administratorId): ?string
    {
        $admin = null === $administratorId ? null : AdminQuery::create()->findPk($administratorId);

        if (null === $admin) {
            return null;
        }

        $name = trim($admin->getFirstname().' '.$admin->getLastname());

        return '' !== $name ? $name : $admin->getLogin();
    }
}
