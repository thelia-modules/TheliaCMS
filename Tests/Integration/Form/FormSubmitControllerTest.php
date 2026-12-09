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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\AntiSpam;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Front\CmsFormSubmitController;
use OpenStudio\CmsBundle\Form\Front\SubmissionFlash;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Thelia\Model\ConfigQuery;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the HTML post of a form says on Thelia: the redirect back to the form (never off the host), the flash of each outcome
 * and the route the form block posts to. Complements `FormSubmissionTest`, which holds the rule itself.
 */
final class FormSubmitControllerTest extends CmsIntegrationTestCase
{
    private const string CODE = 'controller-test';

    private ?Request $pushed = null;

    protected function setUp(): void
    {
        parent::setUp();

        ConfigQuery::write('form_firewall_active', '1');
        ConfigQuery::write('form_firewall_attempts', '6');
        ConfigQuery::write('form_firewall_time_to_wait', '60');
        ConfigQuery::write('store_email', 'shop@example.com');
    }

    protected function tearDown(): void
    {
        if (null !== $this->pushed) {
            $this->getService(RequestStack::class)->pop();
            $this->pushed = null;
        }

        ConfigQuery::resetCache();

        parent::tearDown();
    }

    public function testAMessageGoesBackToTheFormOfThePageItWasPostedFromAndAnAddressOfAnotherHostIsNotFollowed(): void
    {
        $this->aForm();

        $back = $this->post($this->answers(), 'http://localhost/contact?x=1');
        $elsewhere = $this->post($this->answers(1), 'https://evil.example/phish');

        self::assertSame('/contact?x=1#cms-form-'.self::CODE, $back->headers->get('Location'));
        self::assertSame(302, $back->getStatusCode());
        self::assertStringStartsNotWith('https://evil.example', (string) $elsewhere->headers->get('Location'));
        self::assertStringEndsWith('#cms-form-'.self::CODE, (string) $elsewhere->headers->get('Location'));
    }

    public function testALeadIsToldOnTheWayBackOnlyWhenTheFormReportsOneAndTheAgreementWasGiven(): void
    {
        $this->aForm(leadEvent: true, consent: true);

        $this->post([...$this->answers(), 'contact_me' => '1']);
        $agreed = $this->flash();
        $this->post($this->answers(1));
        $declined = $this->flash();

        self::assertTrue($agreed['sent'] ?? false);
        self::assertTrue($agreed['lead'] ?? false);
        self::assertTrue($declined['sent'] ?? false);
        self::assertFalse($declined['lead'] ?? true);
    }

    public function testAnUnknownFormIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $request = Request::create('/cms-form/nothing-here', 'POST', $this->answers());
        $this->getService(CmsFormSubmitController::class)($request, 'nothing-here');
    }

    public function testTheRouteTheFormBlockPostsToIsDeclaredByTheControllerAttribute(): void
    {
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $route = $router->getRouteCollection()->get('cms.form.submit');

        self::assertNotNull($route);
        self::assertSame('/cms-form/{code}', $route->getPath());
        self::assertSame(['POST'], $route->getMethods());
        self::assertSame('[a-z0-9-]+', $route->getRequirement('code'));
        self::assertNull($router->getRouteCollection()->get('cms.api.form'), 'The JSON form is a Symfony host route only.');
    }

    private function aForm(bool $leadEvent = false, bool $consent = false): void
    {
        $rows = $this->getService(PropelFormRows::class);
        $id = $rows->addForm(new FormValues(self::CODE, true, '', true, 365, false, null, $leadEvent), ['en_US' => new FormTexts(title: 'Contact')]);
        $fields = [[FieldType::Text->value, 'name', true], [FieldType::Email->value, 'email', true]];

        if ($consent) {
            $fields[] = [FieldType::Consent->value, 'contact_me', false];
        }

        foreach ($fields as $position => [$type, $name, $required]) {
            $rows->addField($id, $position, new FieldValues($type, $name, $required), ['en_US' => new FieldTexts(label: ucfirst($name))]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function answers(int $display = 0): array
    {
        return [
            'name' => 'Jeanne',
            'email' => 'jeanne@example.com',
            AntiSpam::TRAP_FIELD => '',
            AntiSpam::STAMP_FIELD => $this->getService(AntiSpam::class)->stamp(self::CODE, new \DateTimeImmutable('-'.(10 + $display).' seconds')),
        ];
    }

    /**
     * @param array<string, string> $input
     */
    private function post(array $input, string $referer = 'http://localhost/contact'): \Symfony\Component\HttpFoundation\Response
    {
        $requests = $this->getService(RequestStack::class);
        $main = $requests->getMainRequest();

        if (null === $main) {
            $main = $this->pushed = Request::create('/contact');
            $requests->push($main);
        }

        if (!$main->hasSession()) {
            $main->setSession(new Session(new MockArraySessionStorage()));
        }

        $request = Request::create('/cms-form/'.self::CODE, 'POST', $input, server: ['REMOTE_ADDR' => '203.0.113.90', 'HTTP_REFERER' => $referer]);
        $request->setSession($main->getSession());

        return $this->getService(CmsFormSubmitController::class)($request, self::CODE);
    }

    /**
     * @return array<string, mixed>
     */
    private function flash(): array
    {
        return $this->getService(SubmissionFlash::class)->take(self::CODE);
    }
}
