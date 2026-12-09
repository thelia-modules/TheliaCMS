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

use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Tests\Contract\Security\AdministratorAccessContract;
use Thelia\Model\AdminQuery;
use Thelia\Model\ProfileQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Security\TheliaAdministratorAccess;
use TheliaCMS\Settings\EditorProfileSeeder;
use TheliaCMS\TheliaCMS;

/**
 * The access port on Thelia: an administrator is signed in by the session of
 * the main request, with a profile granting each right level by level, and a
 * write carries the token of the back office.
 */
final class TheliaAdministratorAccessTest extends IntegrationTestCase
{
    use AdministratorAccessContract;
    use SignsInThroughTheSession;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startSessions();
    }

    protected function tearDown(): void
    {
        $this->endSessions();

        parent::tearDown();
    }

    protected function access(): AdministratorAccess
    {
        // The adapter itself: the alias of the port is inlined into the
        // services that ask for it, and gone from the compiled container.
        /** @var AdministratorAccess $access */
        $access = $this->getService(TheliaAdministratorAccess::class);

        return $access;
    }

    protected function signIn(array $grants): int
    {
        return (int) $this->signInWith($grants)->getId();
    }

    protected function signInAsEditor(): void
    {
        // The update seeds the rights first, as on a site that updates: a
        // test database installed before a right has no row for it.
        $migrations = TheliaCMS::everyMigration();
        $version = basename((string) end($migrations), '.sql');
        (new TheliaCMS())->update($version, $version, $this->getPropelConnection());
        ProfileQuery::create()->filterByCode(EditorProfileSeeder::CODE)->delete();
        self::assertTrue((new EditorProfileSeeder())->seed());

        $profile = ProfileQuery::create()->findOneByCode(EditorProfileSeeder::CODE) ?? throw new \LogicException('The profile is seeded.');
        $admin = $this->createFixtureFactory()->admin(['profile' => $profile]);
        $this->signInAs(AdminQuery::create()->findPk($admin->getId()) ?? $admin);
    }

    protected function signInAgain(int $administratorId): void
    {
        $this->signInAs(AdminQuery::create()->findPk($administratorId) ?? throw new \LogicException('The administrator exists.'));
    }

    protected function signOut(): void
    {
        $this->sessionRequest->getSession()->remove('thelia.admin_user');
    }
}
