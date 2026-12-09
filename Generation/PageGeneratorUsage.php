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

namespace TheliaCMS\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use Thelia\Domain\Ai\AiAudience;
use Thelia\Domain\Ai\AiCapability;
use Thelia\Domain\Ai\AiTier;
use Thelia\Domain\Ai\AiTransparency;
use Thelia\Domain\Ai\AsAiUsage;
use Thelia\Domain\Ai\Guardrail\GuardrailMode;

/**
 * The usages `theliacms.page_generation` and `theliacms.page_translation` declared to the AI layer of Thelia, which
 * reads the attribute on a service of the module. The generator of the pages is the core's
 * (`OpenStudio\CmsBundle\Generation\PageGenerator`), and the core names no class of Thelia: the declaration stays
 * here. `GeneratorUsagesTest` holds it equal to the catalogue of the core, field by field.
 */
#[AsAiUsage(
    id: 'theliacms.page_generation',
    purpose: 'Write a page of the site, or change or rewrite a section of it, from a brief typed by the editor.',
    audience: AiAudience::Admin,
    tier: AiTier::Advanced,
    capabilities: [AiCapability::StructuredOutput, AiCapability::Tools, AiCapability::Streaming],
    transparency: AiTransparency::Generative,
    // A file joined to the brief that instructs rather than documents is
    // refused before the call; the merchant may set the mode per usage.
    guardrails: [GeneratorUsages::REFERENCE_FILE_GUARDRAIL => GuardrailMode::Block],
)]
// A translation keeps the sections, the components and the images of its
// source and only writes its texts again: a usage of its own, at a lighter
// tier, which the merchant may raise or budget apart in the AI settings.
#[AsAiUsage(
    id: 'theliacms.page_translation',
    purpose: 'Translate a page of the site, or the content of a catalogue item, from another language of the site.',
    audience: AiAudience::Admin,
    tier: AiTier::Standard,
    capabilities: [AiCapability::StructuredOutput, AiCapability::Tools, AiCapability::Streaming],
    transparency: AiTransparency::Generative,
)]
final readonly class PageGeneratorUsage
{
}
