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

namespace TheliaCMS\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamProgress;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamText;
use Thelia\Domain\Ai\AiGatewayInterface;
use Thelia\Domain\Ai\Exception\AiExceptionInterface;
use Thelia\Domain\Ai\Stream\StreamCompleted;
use Thelia\Domain\Ai\Stream\TextDelta;

/**
 * The port of the core on the AI layer of Thelia. The events of the stream the module does not read (a tool call
 * received, any event to come) are not given on; an exception of the AI layer becomes a refusal, whether it comes
 * with the call or while the stream is read; any other exception passes.
 */
final readonly class TheliaGateway implements Gateway
{
    public function __construct(
        private AiGatewayInterface $gateway,
        private TheliaGatewayTranslation $translation,
    ) {
    }

    public function complete(GatewayRequest $request): GatewayResponse
    {
        try {
            return $this->translation->response($this->gateway->complete($this->translation->request($request)));
        } catch (AiExceptionInterface $exception) {
            throw $this->translation->refusal($exception);
        }
    }

    public function stream(GatewayRequest $request): iterable
    {
        try {
            $events = $this->gateway->stream($this->translation->request($request));
        } catch (AiExceptionInterface $exception) {
            throw $this->translation->refusal($exception);
        }

        return $this->read($events);
    }

    /**
     * @param iterable<object> $events
     *
     * @return \Generator<int, StreamText|StreamEnd|StreamProgress>
     */
    private function read(iterable $events): \Generator
    {
        try {
            foreach ($events as $event) {
                if ($event instanceof TextDelta) {
                    yield new StreamText($event->text);
                } elseif ($event instanceof StreamCompleted) {
                    yield new StreamEnd($this->translation->response($event->response));

                    return;
                } else {
                    yield new StreamProgress();
                }
            }
        } catch (AiExceptionInterface $exception) {
            throw $this->translation->refusal($exception);
        }

        // Reached only when the stream stopped with no end: a cut one, which the module asks again once.
        throw GatewayRefusal::endedWithoutItsEnd();
    }
}
