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

namespace TheliaCMS\Tests\Unit\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GatewayContract;
use OpenStudio\CmsBundle\Tests\Support\Gateway\HostAnswer;
use OpenStudio\CmsBundle\Tests\Support\Gateway\HostFailure;
use OpenStudio\CmsBundle\Tests\Support\Gateway\ReceivedCall;
use PHPUnit\Framework\TestCase;
use Thelia\Domain\Ai\AiActor;
use Thelia\Domain\Ai\AiFinishReason;
use Thelia\Domain\Ai\AiJurisdiction;
use Thelia\Domain\Ai\AiMessage;
use Thelia\Domain\Ai\AiProvenance;
use Thelia\Domain\Ai\AiRequest;
use Thelia\Domain\Ai\AiResponse;
use Thelia\Domain\Ai\AiTokenUsage;
use Thelia\Domain\Ai\AiToolCall;
use Thelia\Domain\Ai\Exception\AiBudgetExceededException;
use Thelia\Domain\Ai\Exception\AiGuardrailBlockedException;
use Thelia\Domain\Ai\Exception\AiJurisdictionRefusedException;
use Thelia\Domain\Ai\Exception\AiKeyDecryptionException;
use Thelia\Domain\Ai\Exception\AiProviderUnavailableException;
use Thelia\Domain\Ai\Exception\AiRateLimitExceededException;
use Thelia\Domain\Ai\Exception\InactiveAiUsageException;
use Thelia\Domain\Ai\Exception\InvalidAiArgumentException;
use Thelia\Domain\Ai\Exception\UnknownAiUsageException;
use Thelia\Domain\Ai\Guardrail\GuardrailMode;
use Thelia\Domain\Ai\Guardrail\GuardrailStage;
use Thelia\Domain\Ai\Guardrail\GuardrailVerdict;
use Thelia\Domain\Ai\Stream\StreamCompleted;
use Thelia\Domain\Ai\Stream\StreamEvent;
use Thelia\Domain\Ai\Stream\TextDelta;
use Thelia\Domain\Ai\Stream\ToolCallReceived;
use TheliaCMS\Generation\Ai\TheliaGateway;
use TheliaCMS\Generation\Ai\TheliaGatewayTranslation;
use TheliaCMS\Tests\Support\FakeAiGateway;

/**
 * The adapter of Thelia holds to the contract of the AI port: the port on the double of the AI layer of the core, with no kernel.
 */
final class TheliaGatewayContractTest extends TestCase
{
    use GatewayContract;

    private FakeAiGateway $host;

    protected function setUp(): void
    {
        $this->host = new FakeAiGateway();
    }

    protected function gateway(): Gateway
    {
        return new TheliaGateway($this->host, new TheliaGatewayTranslation());
    }

    protected function hostAnswers(HostAnswer|HostFailure ...$script): void
    {
        foreach ($script as $step) {
            $this->host->answer($step instanceof HostAnswer ? $this->aiResponse($step) : $this->exception($step));
        }
    }

    protected function hostStreams(array $deltas, HostAnswer $end): void
    {
        $this->host->streamed($deltas, $this->aiResponse($end));
    }

    protected function hostCutsAfter(array $deltas, HostFailure $failure): void
    {
        self::assertSame(RefusalKind::ProviderDown, $failure->kind);
        $exception = $this->exception($failure);
        self::assertInstanceOf(AiProviderUnavailableException::class, $exception);

        $this->host->cutAfter($deltas, $exception);
    }

    protected function hostEndsWithoutAnEnd(array $deltas): void
    {
        $this->host->streamOf(array_map(static fn (string $text): StreamEvent => new TextDelta($text), $deltas));
    }

    protected function hostStreamsAnEventThatIsNeitherTextNorEnd(string $text, HostAnswer $end): void
    {
        $this->host->streamOf([
            new TextDelta($text),
            new ToolCallReceived(new AiToolCall('toolu_1', 'search_pages', [])),
            new StreamCompleted($this->aiResponse($end)),
        ]);
    }

    protected function received(): array
    {
        return array_map(static fn (AiRequest $request): ReceivedCall => new ReceivedCall(
            $request->usageId,
            $request->system,
            array_map(static fn ($message): array => [
                'role' => strtolower($message->role->name),
                'content' => $message->content,
                'callId' => $message->toolCallId,
                'toolCallIds' => array_map(static fn (AiToolCall $call): string => $call->id, $message->toolCalls),
            ], $request->messages),
            array_map(static fn ($text): array => ['source' => $text->source->name, 'reference' => $text->reference, 'content' => $text->content], $request->untrustedContents),
            $request->outputSchema?->name,
            array_map(static fn ($tool): array => ['name' => $tool->name, 'description' => $tool->description, 'schema' => $tool->inputSchema], $request->tools),
            $request->maxOutputTokens,
            $request->providerOptions['anthropic']['effort'] ?? null,
            $request->correlationId,
            // The name of an actor is not read from the AI layer: it is told by comparing with the one the contract sends.
            null === $request->actor ? null : ($request->actor == AiActor::system(self::SYSTEM_ACTOR) ? self::SYSTEM_ACTOR : '(another actor)'),
        ), $this->host->requests);
    }

    public function testTheAiLayerGetsTheRequestTheGeneratorsBuildToday(): void
    {
        $this->hostAnswers(new HostAnswer('x'), new HostAnswer('y'));

        $this->gateway()->complete(new GatewayRequest('theliacms.text', [GatewayMessage::user('Hi')]));
        $this->gateway()->complete(new GatewayRequest('theliacms.text', [GatewayMessage::user('Hi')], effort: 'high'));

        self::assertSame([], $this->host->requests[0]->providerOptions, 'No effort is no option at all.');
        self::assertNull($this->host->requests[0]->actor);
        self::assertSame(['anthropic' => ['effort' => 'high']], $this->host->requests[1]->providerOptions);
    }

    public function testAnAnswerSentBackIsTheMessageTheAiLayerMakesOfTheResponseItGave(): void
    {
        $call = new ToolCall('toolu_1', 'search_pages', ['query' => 'bol']);
        $answer = $this->aiResponse(new HostAnswer('Let me look.', FinishReason::ToolCalls, toolCalls: [$call]));
        $this->host->answer($answer)->answer($this->aiResponse(new HostAnswer('Done.')));
        $request = new GatewayRequest('theliacms.text', [GatewayMessage::user('Hi')]);

        $first = $this->gateway()->complete($request);
        $this->gateway()->complete($request->withMessages(GatewayMessage::answer($first), GatewayMessage::toolResult('toolu_1', 'three pages')));

        self::assertEquals(AiMessage::fromResponse($answer), $this->host->requests[1]->messages[1], 'The response goes back as the AI layer gave it, with what it needs to recognise it.');
    }

    public function testAnExceptionThatIsNotOfTheAiLayerPassesAsItIs(): void
    {
        $this->host->answer(new \DomainException('not the AI layer'));

        $this->expectException(\DomainException::class);

        $this->gateway()->complete(new GatewayRequest('theliacms.text', [GatewayMessage::user('Hi')]));
    }

    private function aiResponse(HostAnswer $answer): AiResponse
    {
        return new AiResponse(
            $answer->text,
            null,
            array_map(static fn (ToolCall $call): AiToolCall => new AiToolCall($call->id, $call->name, $call->arguments), $answer->toolCalls),
            new AiTokenUsage($answer->inputTokens, $answer->outputTokens, $answer->cacheReadTokens, $answer->cacheWriteTokens),
            $answer->cost ?? '0',
            $answer->model,
            'fake',
            match ($answer->finish) {
                FinishReason::Completed => AiFinishReason::Completed,
                FinishReason::ToolCalls => AiFinishReason::ToolCalls,
                FinishReason::MaxTokens => AiFinishReason::MaxTokens,
                FinishReason::ContentFilter => AiFinishReason::ContentFilter,
                FinishReason::Other => AiFinishReason::Other,
            },
            [],
            $answer->logId ?? 0,
            null === $answer->provenance ? null : new AiProvenance($answer->provenance['usage'], $answer->provenance['model'], new \DateTimeImmutable($answer->provenance['generated_at']), $answer->provenance['log_id']),
        );
    }

    private function exception(HostFailure $failure): \Throwable
    {
        return match ($failure->kind) {
            RefusalKind::Budget => new AiBudgetExceededException('theliacms.text'),
            RefusalKind::RateLimit => new AiRateLimitExceededException('theliacms.text'),
            RefusalKind::Jurisdiction => new AiJurisdictionRefusedException('anthropic-main', AiJurisdiction::OutsideEuropeanUnion),
            RefusalKind::UsageOff => new InactiveAiUsageException('theliacms.text'),
            RefusalKind::KeyUnreadable => new AiKeyDecryptionException('anthropic-main'),
            RefusalKind::ProviderDown => new AiProviderUnavailableException('anthropic-main', $failure->retryable, HostFailure::PROVIDER_TEXT, null, $failure->logId),
            RefusalKind::UnknownUsage => new UnknownAiUsageException('theliacms.text'),
            RefusalKind::BlockedByGuardrail => new AiGuardrailBlockedException(new GuardrailVerdict((string) $failure->guardrail, GuardrailStage::Input, false, GuardrailMode::Block, (string) $failure->reason), $failure->logId),
            RefusalKind::Failure => new InvalidAiArgumentException(HostFailure::PROVIDER_TEXT),
        };
    }
}
