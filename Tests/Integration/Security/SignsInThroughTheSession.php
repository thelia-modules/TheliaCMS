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

use OpenStudio\CmsBundle\Security\AccessLevel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Admin;

/**
 * Signs an administrator in without a screen: Thelia reads them from the
 * session of the main request, which the test case may already have pushed.
 * Call startSessions() in setUp() and endSessions() in tearDown().
 */
trait SignsInThroughTheSession
{
    private Request $sessionRequest;

    private bool $pushedTheSessionRequest = false;

    private function startSessions(): void
    {
        $main = $this->requestStack()->getMainRequest();

        if (null === $main) {
            $main = Request::create('/admin/cms/pages');
            $this->requestStack()->push($main);
            $this->pushedTheSessionRequest = true;
        }

        if (!$main->hasSession() || !$main->getSession() instanceof Session) {
            $main->setSession(new Session(new MockArraySessionStorage()));
        }

        $this->sessionRequest = $main;
    }

    private function endSessions(): void
    {
        $this->sessionRequest->getSession()->remove('thelia.admin_user');

        if ($this->pushedTheSessionRequest) {
            $this->requestStack()->pop();
        }
    }

    /**
     * A new administrator whose profile holds exactly these levels.
     *
     * @param array<string, list<AccessLevel>> $grants
     */
    private function signInWith(array $grants): Admin
    {
        $theliaGrants = [];

        foreach ($grants as $right => $levels) {
            $theliaGrants[$right] = array_map(static fn (AccessLevel $level): string => match ($level) {
                AccessLevel::View => AccessManager::VIEW,
                AccessLevel::Create => AccessManager::CREATE,
                AccessLevel::Update => AccessManager::UPDATE,
                AccessLevel::Delete => AccessManager::DELETE,
            }, $levels);
        }

        $admin = $this->createFixtureFactory()->restrictedAdmin($theliaGrants);
        $this->signInAs($admin);

        return $admin;
    }

    private function signInAs(Admin $admin): void
    {
        $this->sessionRequest->getSession()->set('thelia.admin_user', $admin);
    }

    private function requestStack(): RequestStack
    {
        /** @var RequestStack $requests */
        $requests = $this->getService(RequestStack::class);

        return $requests;
    }
}
