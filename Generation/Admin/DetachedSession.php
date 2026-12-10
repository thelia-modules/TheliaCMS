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

namespace TheliaCMS\Generation\Admin;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Session\Session;

/**
 * Runs a call to the model without holding the session of the editor.
 *
 * A session kept in files is locked from the moment it is opened to the end
 * of the script. Symfony writes and closes it before a streamed answer, but
 * the call reads it again (the administrator who asked, the actor the call is
 * billed to), and reading a closed session opens it again: every other screen
 * the editor opens then waits for the end of the call, minutes long when the
 * model takes its time.
 *
 * The call reads a copy instead: the attributes of the session, under its id,
 * in memory. The session itself is written and closed once, before the call,
 * and handed back to the request after it. What the call writes to the copy is
 * not kept: nothing it writes is read by a later request.
 */
final class DetachedSession
{
    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public static function run(Request $request, \Closure $call): mixed
    {
        if (!$request->hasSession()) {
            return $call();
        }

        $session = $request->getSession();
        $copy = new Session(new MockArraySessionStorage($session->getName()));
        $copy->setId($session->getId());
        $copy->replace($session->all());
        $session->save();
        $request->setSession($copy);

        try {
            return $call();
        } finally {
            $request->setSession($session);
        }
    }
}
