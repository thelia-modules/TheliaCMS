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

namespace TheliaCMS\Tests\Unit\Generation;

use FlexyBundle\Toolkit\StoryProviderInterface;
use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Tests\Contract\Component\ToolkitAddressesContract;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use TheliaCMS\Generation\Admin\ToolkitLink;

/**
 * The address of the toolkit on Thelia: the link of the module to the page it hangs in the toolkit of the Flexy theme,
 * given to the screens through the port of the core.
 */
final class ToolkitAddressesTest extends TestCase
{
    use ToolkitAddressesContract;

    protected function setUp(): void
    {
        if (!interface_exists(StoryProviderInterface::class)) {
            self::markTestSkipped('The theme has no toolkit: the section stories cannot load.');
        }
    }

    protected function toolkit(): ToolkitAddresses
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/toolkit/cms-all-sections');

        return new ToolkitLink($urls, true, storiesAvailable: true, showcasePages: false);
    }

    protected function expectedUrl(): string
    {
        return '/toolkit/cms-all-sections';
    }

    public function testTheLinkOfTheModuleIsThePortTheScreensTake(): void
    {
        self::assertInstanceOf(ToolkitAddresses::class, $this->toolkit());
    }
}
