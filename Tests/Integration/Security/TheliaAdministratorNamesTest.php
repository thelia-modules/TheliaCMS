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

namespace TheliaCMS\Tests\Integration\Security;

use OpenStudio\CmsBundle\Security\AdministratorNames;
use OpenStudio\CmsBundle\Tests\Contract\Security\AdministratorNamesContract;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Security\TheliaAdministratorNames;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The names of administrators of the shop: the first and last name, else the login.
 */
final class TheliaAdministratorNamesTest extends CmsIntegrationTestCase
{
    use AdministratorNamesContract;

    protected function names(): AdministratorNames
    {
        return $this->getService(TheliaAdministratorNames::class);
    }

    protected function administratorCalled(string $login, string $firstName, string $lastName): array
    {
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin(['login' => $login, 'firstname' => $firstName, 'lastname' => $lastName]);
        $name = trim($firstName.' '.$lastName);

        return ['id' => (int) $admin->getId(), 'name' => '' === $name ? (string) $admin->getLogin() : $name];
    }
}
