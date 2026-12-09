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

use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use Thelia\Domain\Ai\Twig\AiTransparencyExtension;

/**
 * The mark of a generated page read by the core of Thelia, which wrote it: what a template prints on Thelia is what
 * `ai_provenance_attributes()` and `ai_provenance_label()` print.
 */
final readonly class TheliaProvenanceMarks implements ProvenanceMarks
{
    public function __construct(
        private AiTransparencyExtension $transparency,
    ) {
    }

    public function attributes(array|string|null $stored): string
    {
        return $this->transparency->provenanceAttributes($stored);
    }

    public function sentence(array|string|null $stored, ?string $locale = null): string
    {
        return $this->transparency->provenanceLabel($stored, $locale);
    }
}
