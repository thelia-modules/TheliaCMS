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

namespace TheliaCMS\Tests\Unit\Compat;

use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\EventDispatcher\DependencyInjection\AddEventAliasesPass;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use TheliaCMS\Compat\Legacy2x;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventSubscriber;

/**
 * The module hands the table of event aliases of Symfony the old name of the event: the pass of the listeners registers what
 * listens to it under the name the event is dispatched with.
 */
final class LegacyEventAliasesTest extends TestCase
{
    public function testAListenerOnTheOldNameIsRegisteredUnderTheNewOne(): void
    {
        $container = $this->container();
        $container->setDefinition('a.listener', (new Definition(\stdClass::class))->addTag('kernel.event_listener', ['event' => 'TheliaCMS\Form\SubmissionCheckEvent', 'method' => 'check']));

        $this->compile($container);

        self::assertSame([SubmissionCheckEvent::class], $this->registeredEvents($container));
    }

    public function testASubscriberThatNamesTheOldEventIsRegisteredUnderTheNewOne(): void
    {
        $container = $this->container();
        $container->setDefinition('a.subscriber', (new Definition(OldEventSubscriber::class))->addTag('kernel.event_subscriber'));

        $this->compile($container);

        self::assertSame([SubmissionCheckEvent::class], $this->registeredEvents($container));
    }

    public function testAListenerOnTheNewNameIsLeftAlone(): void
    {
        $container = $this->container();
        $container->setDefinition('a.listener', (new Definition(\stdClass::class))->addTag('kernel.event_listener', ['event' => SubmissionCheckEvent::class, 'method' => 'check']));

        $this->compile($container);

        self::assertSame([SubmissionCheckEvent::class], $this->registeredEvents($container));
    }

    public function testTheTableNamesTheNewNameOfTheEventTheCoreDispatches(): void
    {
        self::assertSame(['TheliaCMS\Form\SubmissionCheckEvent' => SubmissionCheckEvent::class], Legacy2x::EVENTS);
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition('event_dispatcher', new Definition(\Symfony\Component\EventDispatcher\EventDispatcher::class));

        return $container;
    }

    private function compile(ContainerBuilder $container): void
    {
        (new AddEventAliasesPass(Legacy2x::EVENTS))->process($container);
        (new RegisterListenersPass())->process($container);
    }

    /**
     * @return list<string>
     */
    private function registeredEvents(ContainerBuilder $container): array
    {
        $events = [];

        foreach ($container->getDefinition('event_dispatcher')->getMethodCalls() as [$method, $arguments]) {
            if ('addListener' === $method) {
                $events[] = $arguments[0];
            }
        }

        return $events;
    }
}
