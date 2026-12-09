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
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;
use OpenStudio\CmsBundle\Tests\Contract\Form\FormSubmissionContract;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Domain\Localization\Service\LangService;
use Thelia\Domain\Webhook\WebhookStatus;
use Thelia\Model\ConfigQuery;
use Thelia\Model\LangQuery;
use Thelia\Model\WebhookSubscription;
use Thelia\Model\WebhookSubscriptionQuery;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Model\CmsFormSubmissionQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The contract of the rule of a submission, played on Thelia: Propel ports, the mailer of the shop read through the message
 * logger, the webhook of the module read through a mock client.
 */
final class FormSubmissionContractTest extends CmsIntegrationTestCase
{
    use FormSubmissionContract;

    /** @var list<array{type: string, data: array<string, mixed>}> */
    private array $received = [];

    private ?Request $pushed = null;

    protected function setUp(): void
    {
        parent::setUp();

        ConfigQuery::write('form_firewall_active', '1');
        ConfigQuery::write('form_firewall_attempts', '6');
        ConfigQuery::write('form_firewall_time_to_wait', '60');
        ConfigQuery::write('store_email', 'shop@example.com');
        ConfigQuery::write('store_name', 'Test shop');

        $this->mailLog()->reset();
        WebhookSubscriptionQuery::create()->deleteAll($this->getPropelConnection());
        $this->received = [];
        static::getContainer()->set('thelia.webhook.http_client', new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode((string) $options['body'], true, 512, \JSON_THROW_ON_ERROR);
            $this->received[] = ['type' => $body['type'], 'data' => $body['data']];

            return new MockResponse('ok', ['http_code' => 200]);
        }));
        (new WebhookSubscription())
            ->setTitle('Contract')
            ->setUrl('https://hooks.example.com/in')
            ->setSecret('whsec_contract')
            ->setEvents(json_encode(['cms_form.submitted'], \JSON_THROW_ON_ERROR))
            ->setPayloadMode(WebhookStatus::PAYLOAD_FULL)
            ->setStatus(WebhookStatus::SUBSCRIPTION_ACTIVE)
            ->save($this->getPropelConnection());
        $this->visitorReads('en_US');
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

    protected function formRows(): FormRows
    {
        return $this->getService(PropelFormRows::class);
    }

    protected function submission(): FormSubmission
    {
        return $this->getService(FormSubmission::class);
    }

    protected function antiSpam(): AntiSpam
    {
        return $this->getService(AntiSpam::class);
    }

    protected function events(): EventDispatcherInterface
    {
        $events = static::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);

        return $events;
    }

    protected function visitorReads(string $locale): void
    {
        $requests = $this->getService(RequestStack::class);

        if (null === $this->pushed && null === $requests->getMainRequest()) {
            $this->pushed = Request::create('/contact');
            $requests->push($this->pushed);
        }

        $main = $requests->getMainRequest();
        self::assertInstanceOf(Request::class, $main);
        $main->setSession(new Session(new MockArraySessionStorage()));
        $lang = LangQuery::create()->findOneByLocale($locale);
        self::assertNotNull($lang, 'The test shop has the language.');
        $this->getService(LangService::class)->setLang($lang);
    }

    protected function senderLimit(): SenderRateLimit
    {
        return new SenderRateLimit(true, 6, 60);
    }

    protected function senderAddress(): string
    {
        return 'shop@example.com';
    }

    protected function senderName(): string
    {
        return 'Test shop';
    }

    protected function hostHasTheAnswersScreen(): bool
    {
        return true;
    }

    protected function keptBy(int $formId): array
    {
        $kept = [];

        foreach (CmsFormSubmissionQuery::create()->filterByFormId($formId)->orderById()->find() as $row) {
            $kept[] = ['email' => $row->getEmail(), 'locale' => (string) $row->getLocale(), 'id' => (int) $row->getId(), 'ipHash' => $row->getIpHash(), 'data' => (string) $row->getData()];
        }

        return $kept;
    }

    protected function mails(): array
    {
        $mails = [];

        foreach ($this->mailLog()->getEvents()->getMessages() as $message) {
            if ($message instanceof Email) {
                $mails[] = [
                    'from' => $this->addresses($message->getFrom()),
                    'fromName' => $message->getFrom()[0]->getName(),
                    'to' => $this->addresses($message->getTo()),
                    'replyTo' => $this->addresses($message->getReplyTo()),
                    'subject' => (string) $message->getSubject(),
                    'html' => (string) $message->getHtmlBody(),
                    'text' => (string) $message->getTextBody(),
                ];
            }
        }

        return $mails;
    }

    protected function told(): array
    {
        return array_map(static fn (array $webhook): array => [
            'form' => (string) $webhook['data']['form'],
            'id' => (int) $webhook['data']['id'],
            'locale' => (string) $webhook['data']['locale'],
        ], $this->received);
    }

    private function mailLog(): MessageLoggerListener
    {
        $log = static::getContainer()->get('mailer.message_logger_listener');
        self::assertInstanceOf(MessageLoggerListener::class, $log);

        return $log;
    }

    /**
     * @param array<Address> $addresses
     *
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_map(static fn (Address $address): string => $address->getAddress(), array_values($addresses));
    }
}
