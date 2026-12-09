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

namespace TheliaCMS\Generation\Text;

use Thelia\Domain\Ai\AiAudience;
use Thelia\Domain\Ai\AiCapability;
use Thelia\Domain\Ai\AiTier;
use Thelia\Domain\Ai\AiTransparency;
use Thelia\Domain\Ai\AsAiUsage;

/**
 * The usage `theliacms.text` declared to the AI layer of Thelia, which reads the attribute on a service of the module.
 * The generator of the texts is the core's (`OpenStudio\CmsBundle\Generation\Text\TextGenerator`), and the core
 * names no class of Thelia: the declaration stays here. `GeneratorUsagesTest` holds it equal to the catalogue of the
 * core, field by field.
 */
#[AsAiUsage(
    id: 'theliacms.text',
    purpose: 'Write the text of one rich-text field of the back office (summary, description, conclusion) from a brief typed by the editor.',
    audience: AiAudience::Admin,
    tier: AiTier::Standard,
    capabilities: [AiCapability::StructuredOutput, AiCapability::Tools],
    transparency: AiTransparency::Generative,
)]
final readonly class TextGeneratorUsage
{
}
