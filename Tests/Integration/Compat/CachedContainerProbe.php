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

namespace TheliaCMS\Tests\Integration\Compat;

use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use TheliaCMS\Tests\Fixtures\Legacy2x\NeedsTheOldRegistry;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventListener;

/**
 * Played in a process of its own by `ModuleWrittenFor2xTest` (the file is named by the PHPUnit command, the name of the class does
 * not end with `Test` so no suite picks it up): the process boots a container that another process already compiled, the way a
 * request of a production site does, so nothing was loaded by the compilation. A listener typed on an old name must still be called.
 */
final class CachedContainerProbe extends KernelTestCase
{
    public const string FOLDER_VARIABLE = 'LEGACY_2X_CACHE_FOLDER';

    protected static function getKernelClass(): string
    {
        return Legacy2xKernel::class;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        CompatKernel::$cacheFolder = (string) getenv(self::FOLDER_VARIABLE);
        self::assertNotSame('', CompatKernel::$cacheFolder, 'The folder of the compiled container is named by the parent test.');
        self::assertDirectoryExists(\dirname(__DIR__, 6).'/var/cache/'.CompatKernel::$cacheFolder);
    }

    public function testTheOldNamesTheServicesMentionAreLoadedByTheBootAndTheListenerIsCalled(): void
    {
        self::bootKernel();

        self::assertTrue(class_exists('TheliaCMS\Form\SubmissionCheckEvent', false), 'The boot loaded the alias of the event.');
        self::assertTrue(class_exists('TheliaCMS\Page\Kind\KindContents', false), 'The boot loaded the alias of the registry.');

        $container = static::getContainer();
        $check = new SubmissionCheckEvent(OldEventListener::FORM, Request::create('/'));
        $container->get('event_dispatcher')->dispatch($check);

        self::assertSame(OldEventListener::REFUSAL, $check->refusal());
        self::assertInstanceOf(NeedsTheOldRegistry::class, $container->get(NeedsTheOldRegistry::class));
    }
}
