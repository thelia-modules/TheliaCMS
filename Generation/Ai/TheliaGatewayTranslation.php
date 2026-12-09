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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\MessageRole;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedSource;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedText;
use Thelia\Domain\Ai\AiActor;
use Thelia\Domain\Ai\AiFinishReason;
use Thelia\Domain\Ai\AiMessage;
use Thelia\Domain\Ai\AiOutputSchema;
use Thelia\Domain\Ai\AiRequest;
use Thelia\Domain\Ai\AiResponse;
use Thelia\Domain\Ai\AiToolCall;
use Thelia\Domain\Ai\AiToolDefinition;
use Thelia\Domain\Ai\Exception\AiBudgetExceededException;
use Thelia\Domain\Ai\Exception\AiExceptionInterface;
use Thelia\Domain\Ai\Exception\AiGuardrailBlockedException;
use Thelia\Domain\Ai\Exception\AiJurisdictionRefusedException;
use Thelia\Domain\Ai\Exception\AiKeyDecryptionException;
use Thelia\Domain\Ai\Exception\AiProviderUnavailableException;
use Thelia\Domain\Ai\Exception\AiRateLimitExceededException;
use Thelia\Domain\Ai\Exception\InactiveAiUsageException;
use Thelia\Domain\Ai\Exception\UnknownAiUsageException;
use Thelia\Domain\Ai\UntrustedContent;
use Thelia\Domain\Ai\UntrustedSource as ThelUntrustedSource;

/**
 * The two-way translation between the port of the core and the AI layer of Thelia: the request the generators build
 * today, field for field, and what comes back.
 */
final readonly class TheliaGatewayTranslation
{
    public function request(GatewayRequest $request): AiRequest
    {
        return new AiRequest(
            $request->usage,
            array_map($this->message(...), $request->messages),
            $request->system,
            untrustedContents: array_map($this->untrusted(...), $request->untrusted),
            outputSchema: null === $request->schema ? null : new AiOutputSchema($request->schema->name, $request->schema->jsonSchema),
            tools: array_map(static fn ($tool): AiToolDefinition => new AiToolDefinition($tool->name, $tool->description, $tool->inputSchema), $request->tools),
            maxOutputTokens: $request->maxOutputTokens,
            providerOptions: null === $request->effort ? [] : ['anthropic' => ['effort' => $request->effort]],
            correlationId: $request->correlationId,
            actor: null === $request->systemActor ? null : AiActor::system($request->systemActor),
        );
    }

    public function message(GatewayMessage $message): AiMessage
    {
        if (null !== $message->answered) {
            $state = $message->answered->hostState;

            return $state instanceof AiResponse
                ? AiMessage::fromResponse($state)
                : AiMessage::assistant($message->answered->text, array_map(static fn (ToolCall $call): AiToolCall => new AiToolCall($call->id, $call->name, $call->arguments), $message->answered->toolCalls));
        }

        return match ($message->role) {
            MessageRole::User => AiMessage::user($message->content),
            MessageRole::Assistant => AiMessage::assistant($message->content),
            MessageRole::Tool => AiMessage::toolResult((string) $message->callId, $message->content),
        };
    }

    public function response(AiResponse $response): GatewayResponse
    {
        return new GatewayResponse(
            $response->text,
            $response->model,
            match ($response->finishReason) {
                AiFinishReason::Completed => FinishReason::Completed,
                AiFinishReason::ToolCalls => FinishReason::ToolCalls,
                AiFinishReason::MaxTokens => FinishReason::MaxTokens,
                AiFinishReason::ContentFilter => FinishReason::ContentFilter,
                default => FinishReason::Other,
            },
            $response->tokenUsage->inputTokens,
            $response->tokenUsage->outputTokens,
            $response->tokenUsage->cacheReadTokens,
            $response->tokenUsage->cacheWriteTokens,
            $response->cost,
            $response->logId,
            null === $response->provenance ? null : Provenance::fromStored($response->provenance->toArray()),
            array_map(static fn (AiToolCall $call): ToolCall => new ToolCall($call->id, $call->name, $call->arguments), $response->toolCalls),
            $response,
        );
    }

    /**
     * The refusal of the port for an exception of the AI layer. The text of the provider is dropped; the exception is
     * kept as the previous one.
     */
    public function refusal(AiExceptionInterface $exception): GatewayRefusal
    {
        return match (true) {
            $exception instanceof AiBudgetExceededException => GatewayRefusal::budget(previous: $exception),
            $exception instanceof AiRateLimitExceededException => GatewayRefusal::rateLimit(previous: $exception),
            $exception instanceof AiJurisdictionRefusedException => GatewayRefusal::jurisdiction(previous: $exception),
            $exception instanceof InactiveAiUsageException => GatewayRefusal::usageOff(previous: $exception),
            $exception instanceof AiKeyDecryptionException => GatewayRefusal::keyUnreadable(previous: $exception),
            $exception instanceof AiProviderUnavailableException => GatewayRefusal::providerDown($exception->retryable, $exception->logId, $exception),
            $exception instanceof UnknownAiUsageException => GatewayRefusal::unknownUsage(previous: $exception),
            $exception instanceof AiGuardrailBlockedException => GatewayRefusal::blockedByGuardrail($exception->verdict->guardrail, $exception->verdict->reason, $exception->logId, $exception),
            default => GatewayRefusal::failure(previous: $exception),
        };
    }

    private function untrusted(UntrustedText $text): UntrustedContent
    {
        return new UntrustedContent(
            match ($text->source) {
                UntrustedSource::Document => ThelUntrustedSource::Document,
                UntrustedSource::WebPage => ThelUntrustedSource::WebPage,
                UntrustedSource::VisitorInput => ThelUntrustedSource::VisitorInput,
            },
            $text->content,
            $text->reference,
        );
    }
}
