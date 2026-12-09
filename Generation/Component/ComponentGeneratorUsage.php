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

namespace TheliaCMS\Generation\Component;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use Thelia\Domain\Ai\AiAudience;
use Thelia\Domain\Ai\AiCapability;
use Thelia\Domain\Ai\AiTier;
use Thelia\Domain\Ai\AiTransparency;
use Thelia\Domain\Ai\AsAiUsage;
use Thelia\Domain\Ai\Guardrail\GuardrailMode;

/**
 * The usage `theliacms.component` declared to the AI layer of Thelia, which reads the attribute on a service of the
 * module. The generator of the components is the core's (`OpenStudio\CmsBundle\Generation\Component\ComponentGenerator`),
 * and the core names no class of Thelia: the declaration stays here. `GeneratorUsagesTest` holds it equal to the
 * catalogue of the core, field by field.
 */
#[AsAiUsage(
    id: 'theliacms.component',
    purpose: 'Write a component of the site (its template, its styles and its props) from a request typed in the back office.',
    audience: AiAudience::Admin,
    tier: AiTier::Advanced,
    capabilities: [AiCapability::StructuredOutput, AiCapability::Streaming],
    transparency: AiTransparency::Generative,
    // A file joined to the request that instructs rather than documents is
    // refused before the call, as on the brief of a page.
    guardrails: [GeneratorUsages::REFERENCE_FILE_GUARDRAIL => GuardrailMode::Block],
)]
final readonly class ComponentGeneratorUsage
{
}
