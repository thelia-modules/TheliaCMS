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

namespace TheliaCMS\Tests\Unit\Generation\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Session\Session;
use TheliaCMS\Generation\Admin\DetachedSession;

/**
 * A call to the model reads the session of the editor without opening it
 * again: opened, a session kept in files stays locked to the end of the call,
 * and every other screen of the editor waits for it.
 */
final class DetachedSessionTest extends TestCase
{
    public function testTheCallReadsTheSessionWithoutOpeningItAgain(): void
    {
        [$request, $storage] = $this->requestClosedBeforeTheStream();

        $read = DetachedSession::run($request, static function () use ($request, $storage): array {
            $session = $request->getSession();
            \assert($session instanceof Session);

            return [$session->getAdminUser(), $session->getId(), $storage->isStarted()];
        });

        self::assertSame(['admin-7', 'editor-session', false], $read, 'The call reads the administrator and the id, the session itself stays closed.');
    }

    public function testTheRequestHasItsOwnSessionBackAfterTheCall(): void
    {
        [$request] = $this->requestClosedBeforeTheStream();
        $session = $request->getSession();

        DetachedSession::run($request, static fn (): null => null);

        self::assertSame($session, $request->getSession());
    }

    public function testTheRequestHasItsOwnSessionBackWhenTheCallFails(): void
    {
        [$request] = $this->requestClosedBeforeTheStream();
        $session = $request->getSession();

        $failure = null;

        try {
            DetachedSession::run($request, static fn (): never => throw new \RuntimeException('the model failed'));
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure, 'The failure of the call goes through.');
        self::assertSame($session, $request->getSession());
    }

    public function testARequestWithoutASessionRunsTheCall(): void
    {
        self::assertSame('written', DetachedSession::run(new Request(), static fn (): string => 'written'));
    }

    /**
     * The request as the stream finds it: its session written and closed by
     * Symfony before the answer, the administrator in it.
     *
     * @return array{0: Request, 1: MockArraySessionStorage}
     */
    private function requestClosedBeforeTheStream(): array
    {
        $storage = new MockArraySessionStorage();
        $storage->setId('editor-session');
        $session = new Session($storage);
        $session->set('thelia.admin_user', 'admin-7');
        $session->save();

        $request = new Request();
        $request->setSession($session);

        return [$request, $storage];
    }
}
