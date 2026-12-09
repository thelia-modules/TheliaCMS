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

use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * The conversions wait on the heavy queue of the core of Thelia, where its jobs
 * screen lists them.
 */
final readonly class MessengerVideoConversionQueue implements VideoConversionQueue
{
    /**
     * The queue of the heavy jobs of the core (exports, imports): a conversion
     * runs for minutes and must not hold up the mails of the shop. Without a
     * queue configured (`MESSENGER_TRANSPORT_DSN` empty) the core runs it at
     * once, in the request that sent the video.
     */
    public const string TRANSPORT = 'async_heavy';

    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function push(int $conversionId): void
    {
        $this->bus->dispatch(new Envelope(new ConvertVideo($conversionId), [new TransportNamesStamp([self::TRANSPORT])]));
    }
}
