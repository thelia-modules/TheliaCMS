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

namespace TheliaCMS\Tests\Integration\Media\Video;

use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\Video\FfmpegBinary;
use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use OpenStudio\CmsBundle\Media\Video\VideoConverter;
use OpenStudio\CmsBundle\Tests\Contract\Media\VideoConversionQueueContract;
use OpenStudio\CmsBundle\Tests\Support\FakeProcessExecutor;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Media\Library\TheliaMediaLibrary;
use TheliaCMS\Media\Video\ConvertVideo;
use TheliaCMS\Media\Video\ConvertVideoHandler;
use TheliaCMS\Media\Video\MessengerVideoConversionQueue;
use TheliaCMS\Media\Video\PropelVideoConversionRows;
use TheliaCMS\Model\CmsVideoConversionQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\Service\LibraryImageService;

/**
 * The queue of the conversions on Thelia: the job of the heavy queue of the
 * core, played by its handler. A conversion whose video is gone from the
 * library is the one a handler ends by forgetting its row, whatever ffmpeg.
 */
final class MessengerVideoConversionQueueTest extends CmsIntegrationTestCase
{
    use VideoConversionQueueContract;

    /** @var list<Envelope> */
    private array $dispatched = [];

    private ?VideoConversionQueue $queue = null;

    protected function queue(): VideoConversionQueue
    {
        return $this->queue ??= new MessengerVideoConversionQueue(new class($this->dispatched) implements MessageBusInterface {
            /** @param list<Envelope> $dispatched */
            public function __construct(public array &$dispatched)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                return $this->dispatched[] = Envelope::wrap($message, $stamps);
            }
        });
    }

    protected function waitingConversion(): int
    {
        return (new PropelVideoConversionRows())->queue(random_int(1000000, 1900000000));
    }

    protected function runWhatTheHostRuns(): void
    {
        $executor = new FakeProcessExecutor();
        $handler = new ConvertVideoHandler(new VideoConverter(
            $this->getService(TheliaLanguages::class),
            new FfmpegBinary($executor),
            $executor,
            new TheliaMediaLibrary($this->getService(LibraryImageService::class)),
            $this->getService(CmsMediaLibrary::class),
            new PropelVideoConversionRows(),
        ));

        foreach ($this->dispatched as $envelope) {
            $message = $envelope->getMessage();
            self::assertInstanceOf(ConvertVideo::class, $message);
            $handler($message);
        }
    }

    protected function isConverted(int $conversionId): bool
    {
        return null === CmsVideoConversionQuery::create()->findPk($conversionId);
    }

    public function testAPushIsOneJobOnTheHeavyQueueThatCarriesTheIdOnly(): void
    {
        $queue = $this->queue();

        $queue->push(41);

        self::assertCount(1, $this->dispatched);
        $message = $this->dispatched[0]->getMessage();
        self::assertInstanceOf(ConvertVideo::class, $message);
        self::assertSame(41, $message->conversionId);
        self::assertSame(['async_heavy'], $this->dispatched[0]->last(TransportNamesStamp::class)?->getTransportNames());
        self::assertCount(1, $this->dispatched[0]->all(), 'No other stamp: the queue of Thelia routes the rest.');
        self::assertSame('Conversion of the video of the media library, row 41.', $message->describe());
    }
}
