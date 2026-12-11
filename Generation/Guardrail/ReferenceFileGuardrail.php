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

namespace TheliaCMS\Generation\Guardrail;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedSource as GatewayUntrustedSource;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UntrustedText;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudge;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileVerdict;
use Thelia\Domain\Ai\AiAudience;
use Thelia\Domain\Ai\AiJurisdiction;
use Thelia\Domain\Ai\AiMessageRole;
use Thelia\Domain\Ai\AiRequest;
use Thelia\Domain\Ai\AiTier;
use Thelia\Domain\Ai\AiTransparency;
use Thelia\Domain\Ai\AiUsageRegistryInterface;
use Thelia\Domain\Ai\AsAiUsage;
use Thelia\Domain\Ai\Exception\AiKeyDecryptionException;
use Thelia\Domain\Ai\Exception\InactiveAiUsageException;
use Thelia\Domain\Ai\Guardrail\AiGuardrailAvailabilityInterface;
use Thelia\Domain\Ai\Guardrail\AiGuardrailInterface;
use Thelia\Domain\Ai\Guardrail\GuardrailAvailability;
use Thelia\Domain\Ai\Guardrail\GuardrailStage;
use Thelia\Domain\Ai\Guardrail\GuardrailVerdict;
use Thelia\Domain\Ai\Provider\AiTargetResolver;
use Thelia\Domain\Ai\Service\AiSettings;
use Thelia\Domain\Ai\UntrustedSource;

/**
 * The judge of a file joined to a brief, or to the request of a component,
 * plugged into the guardrail layer of the AI of Thelia: the judging is the
 * core's (ReferenceFileJudge, which says what it reads and how), this class
 * hands it the request the layer inspects and gives its verdict back in the
 * words of the layer.
 *
 * An optional guardrail of the AI layer of the core, listed in `block` mode
 * by the usage `theliacms.page_generation`; the merchant sees it in the
 * register of usages, reads its verdicts in the log and may set its mode.
 * The usage `theliacms.component` lists it the same way. The layer runs it
 * at the input stage, before the paid call.
 */
#[AsAiUsage(
    id: ReferenceFileGuardrail::USAGE,
    purpose: ReferenceFileGuardrail::PURPOSE,
    audience: AiAudience::System,
    tier: AiTier::Fast,
    transparency: AiTransparency::None,
)]
final readonly class ReferenceFileGuardrail implements AiGuardrailInterface, AiGuardrailAvailabilityInterface
{
    public const string NAME = ReferenceFileJudge::NAME;

    public const string USAGE = ReferenceFileJudge::USAGE;

    public const string PURPOSE = 'Judges whether a file joined to the brief of a page, to a change asked on it or to the request of a component, reads as a document to write from or as instructions.';

    /** The reason of the verdict when the file instructs rather than documents. */
    public const string REJECTED = ReferenceFileVerdict::Instructions->value;

    public function __construct(
        private ReferenceFileJudge $judge,
        private AiUsageRegistryInterface $usages,
        private AiTargetResolver $targets,
        private AiSettings $settings,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function supports(GuardrailStage $stage): bool
    {
        return GuardrailStage::Input === $stage;
    }

    public function availability(): GuardrailAvailability
    {
        if (!$this->usages->isActive(self::USAGE)) {
            return GuardrailAvailability::unusable(GuardrailAvailability::INACTIVE);
        }

        try {
            $target = $this->targets->resolve(self::USAGE);
        } catch (InactiveAiUsageException) {
            return GuardrailAvailability::unusable(GuardrailAvailability::NO_MODEL);
        } catch (AiKeyDecryptionException) {
            return GuardrailAvailability::unusable(GuardrailAvailability::NO_CONNECTION);
        }

        if ($this->settings->isEuropeanUnionOnly() && AiJurisdiction::EuropeanUnion !== $target->jurisdiction) {
            return GuardrailAvailability::unusable(GuardrailAvailability::JURISDICTION);
        }

        return GuardrailAvailability::usable();
    }

    public function inspect(GuardrailStage $stage, AiRequest $request, ?string $output): GuardrailVerdict
    {
        $documents = [];

        foreach ($request->untrustedContents as $content) {
            if (UntrustedSource::Document === $content->source) {
                $documents[] = new UntrustedText(GatewayUntrustedSource::Document, $content->content, $content->reference);
            }
        }

        try {
            $verdict = $this->judge->judge($request->usageId, self::awaitsTheModel($request), self::requestOf($request), $documents, $request->correlationId);
        } catch (GatewayRefusal $refusal) {
            // Goes up as the exception of the host it came from.
            throw $refusal->getPrevious() ?? $refusal;
        }

        return match ($verdict) {
            ReferenceFileVerdict::Material => GuardrailVerdict::pass(self::NAME, $stage),
            ReferenceFileVerdict::Unavailable => GuardrailVerdict::fail(self::NAME, $stage, GuardrailAvailability::UNAVAILABLE),
            ReferenceFileVerdict::Jurisdiction => GuardrailVerdict::fail(self::NAME, $stage, GuardrailAvailability::JURISDICTION),
            default => GuardrailVerdict::fail(self::NAME, $stage, $verdict->value),
        };
    }

    /**
     * A request the model has yet to answer: its last message is the user's
     * (ReferenceFileJudge::awaitsTheModel()).
     */
    private static function awaitsTheModel(AiRequest $request): bool
    {
        $last = $request->messages[\count($request->messages) - 1] ?? null;

        return null !== $last && AiMessageRole::User === $last->role;
    }

    /**
     * What the editor asked: the last message of the user, which the
     * generator writes from the site, the page and the brief, after the
     * earlier turns of the thread of the page.
     */
    private static function requestOf(AiRequest $request): string
    {
        $asked = '(no request)';

        foreach ($request->messages as $message) {
            if (AiMessageRole::User === $message->role && '' !== trim($message->content)) {
                $asked = $message->content;
            }
        }

        return $asked;
    }
}
