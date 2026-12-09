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

namespace TheliaCMS\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\SiteMediaLibrary;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Thelia\Core\Event\TheliaEvents;

/**
 * Hands the media library of the container to `SiteMediaLibrary` once the
 * kernel has booted.
 */
final readonly class SiteMediaLibraryBoot
{
    public function __construct(
        #[AutowireServiceClosure(MediaLibrary::class)]
        private \Closure $library,
    ) {
    }

    #[AsEventListener(event: TheliaEvents::BOOT)]
    public function __invoke(): void
    {
        SiteMediaLibrary::from($this->library);
    }
}
