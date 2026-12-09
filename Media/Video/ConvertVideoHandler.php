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

namespace TheliaCMS\Media\Video;

use OpenStudio\CmsBundle\Media\Video\VideoConverter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Plays the job of the heavy queue of the core: the conversion itself is the
 * one of the bundle, whatever the host.
 */
#[AsMessageHandler]
final readonly class ConvertVideoHandler
{
    public function __construct(private VideoConverter $converter)
    {
    }

    public function __invoke(ConvertVideo $message): void
    {
        $this->converter->convert($message->conversionId);
    }
}
