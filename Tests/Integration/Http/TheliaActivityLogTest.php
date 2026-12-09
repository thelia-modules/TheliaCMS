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

namespace TheliaCMS\Tests\Integration\Http;

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Tests\Contract\Http\ActivityLogContract;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\Admin;
use Thelia\Model\AdminLog;
use Thelia\Model\AdminLogQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Page\Admin\CmsActivityLog;
use TheliaCMS\Tests\Integration\Security\SignsInThroughTheSession;

/**
 * The activity log on Thelia: an entry of the system log of the back office, signed with the login of the
 * administrator of the session.
 */
final class TheliaActivityLogTest extends IntegrationTestCase
{
    use ActivityLogContract;
    use SignsInThroughTheSession;

    private int $lastEntry = 0;

    private ?Admin $signedIn = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startSessions();
        $this->lastEntry = (int) AdminLogQuery::create()->orderById('desc')->findOne()?->getId();
    }

    protected function tearDown(): void
    {
        $this->endSessions();

        parent::tearDown();
    }

    protected function activityLog(): ActivityLog
    {
        // The adapter itself: the alias of the port is inlined into the services that ask for it.
        /** @var ActivityLog $log */
        $log = $this->getService(CmsActivityLog::class);

        return $log;
    }

    protected function inARequest(): void
    {
        $this->signedIn = $this->createFixtureFactory()->admin();
        $this->signInAs($this->signedIn);
        $stack = $this->getService(RequestStack::class);
        $request = Request::create('/admin/cms/tags');
        $request->setSession($this->sessionRequest->getSession());
        $stack->push($request);
    }

    protected function outsideARequest(): void
    {
        $stack = $this->getService(RequestStack::class);

        while (null !== $stack->pop()) {
            // The requests of the test case go: a command has none.
        }
    }

    protected function recorded(): array
    {
        $entries = [];

        foreach (AdminLogQuery::create()->filterById($this->lastEntry, \Propel\Runtime\ActiveQuery\Criteria::GREATER_THAN)->orderById()->find() as $entry) {
            \assert($entry instanceof AdminLog);
            $entries[] = [
                'action' => (string) $entry->getAction(),
                'resource' => (string) $entry->getResource(),
                'objectId' => (int) $entry->getResourceId(),
                'message' => (string) $entry->getMessage(),
                'administrator' => (string) $entry->getAdminLogin(),
            ];
        }

        return $entries;
    }

    protected function administratorSignedIn(): string
    {
        return (string) $this->signedIn?->getLogin();
    }
}
