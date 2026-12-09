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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SettingStoreContract;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\LangQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Settings\ModuleConfigSettingStore;

/**
 * The store of the settings on Thelia: `module_config`, scoped to the module,
 * whose values Thelia keeps per locale while the module names none.
 */
final class ModuleConfigSettingStoreTest extends IntegrationTestCase
{
    use SettingStoreContract;

    protected function store(): SettingStore
    {
        // The adapter itself: the alias of the port is inlined into the
        // services that ask for it, and gone from the compiled container.
        /** @var SettingStore $store */
        $store = $this->getService(ModuleConfigSettingStore::class);

        return $store;
    }

    protected function inAnotherLanguage(\Closure $read): mixed
    {
        $default = LangQuery::create()->findOneByByDefault(1) ?? throw new \LogicException('The shop has a default language.');
        $other = LangQuery::create()->filterById($default->getId(), '<>')->findOne() ?? throw new \LogicException('The shop has a second language.');

        $request = Request::create('/');
        $request->setLocale($other->getLocale());
        $session = new Session(new MockArraySessionStorage());
        $session->setLang($other);
        $request->setSession($session);

        $this->requests()->push($request);

        try {
            return $read();
        } finally {
            $this->requests()->pop();
        }
    }

    protected function withNoRequest(\Closure $read): mixed
    {
        $kept = [];

        while (null !== $request = $this->requests()->pop()) {
            $kept[] = $request;
        }

        try {
            return $read();
        } finally {
            foreach (array_reverse($kept) as $request) {
                $this->requests()->push($request);
            }
        }
    }

    private function requests(): RequestStack
    {
        /** @var RequestStack $requests */
        $requests = $this->getService(RequestStack::class);

        return $requests;
    }
}
