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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use Twig\Environment;

/**
 * The neutral partials of `@CmsAdmin` on Thelia are relays: each prints what the component or the hook of the Thelia
 * back office prints for the same parameters, byte for byte.
 */
final class AdminPartialsRelayTest extends AdminScreenTestCase
{
    public function testThePaginationRelayPrintsTheComponentOfTheBackOffice(): void
    {
        $twig = $this->twig();
        $parameters = ['route' => 'admin.cms.pages.list', 'current_page' => 4, 'last_page' => 21, 'route_params' => ['q' => 'a b', 'tag' => '', 'edit_locale' => 'fr_FR'], 'testid' => 'cms-pages-pagination'];

        $relay = $twig->render('@CmsAdmin/_pagination.html.twig', $parameters);
        $component = $twig->createTemplate("{{ component('BoPagination', { route: route, currentPage: current_page, lastPage: last_page, routeParams: route_params, align: 'center', spacing: '', testid: testid }) }}")->render($parameters);

        self::assertSame($component, $relay);
        self::assertStringContainsString('data-testid="cms-pages-pagination"', $relay);
        self::assertStringContainsString('page=5', $relay);
        self::assertStringContainsString('q=a%20b', $relay);
        self::assertStringNotContainsString('tag=', $relay, 'An empty filter is dropped.');
        self::assertStringContainsString('edit_locale=fr_FR', $relay);
        self::assertStringContainsString('justify-content-center', $relay);
        self::assertStringNotContainsString('mt-4', $relay, 'No spacing: the footer of the card gives it.');
    }

    public function testThePaginationRelayPrintsNothingForASinglePage(): void
    {
        self::assertSame('', trim($this->twig()->render('@CmsAdmin/_pagination.html.twig', ['route' => 'admin.cms.pages.list', 'current_page' => 1, 'last_page' => 1, 'route_params' => [], 'testid' => 'x'])));
    }

    public function testTheEditorScriptsRelayPrintsTheHookOfTheBackOffice(): void
    {
        // A screen first: the hooks of the back office are registered for a request of it.
        $this->screen('/admin/cms/tags');
        $twig = $this->twig();

        $relay = $twig->render('@CmsAdmin/_editor_scripts.html.twig', ['location' => 'cms-page-edit-js']);
        $hook = $twig->createTemplate("{{ safe_hook('wysiwyg.js', { location: location }) }}")->render(['location' => 'cms-page-edit-js']);

        self::assertSame($hook, $relay);
    }

    public function testTheHookCardsRelayPrintsTheCardsOfTheBackOffice(): void
    {
        $this->screen('/admin/cms/tags');
        $twig = $this->twig();
        $parameters = ['hooks' => ['cmspage.seo.update-form', 'tab-seo.update-form'], 'parameters' => ['cmspage_id' => 1, 'id' => 1, 'type' => 'cmspage', 'fields' => ['json_data']]];

        $relay = $twig->render('@CmsAdmin/_hook_cards.html.twig', $parameters);
        $cards = $twig->createTemplate('{{ hook_cards(hooks, parameters) }}')->render($parameters);

        self::assertSame($cards, $relay);
    }

    private function twig(): Environment
    {
        // The component builds its links from a request.
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);

        if (null === $requests->getCurrentRequest()) {
            $requests->push(Request::create('/admin/cms/pages'));
        }

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }
}
