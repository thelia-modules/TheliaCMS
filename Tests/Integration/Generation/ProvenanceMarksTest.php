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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Tests\Contract\Generation\ProvenanceMarksContract;
use TheliaCMS\Generation\TheliaProvenanceMarks;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The mark of a generated page on Thelia, over the transparency tools of its core.
 */
final class ProvenanceMarksTest extends CmsIntegrationTestCase
{
    use ProvenanceMarksContract;

    protected function marks(): ProvenanceMarks
    {
        return $this->getService(TheliaProvenanceMarks::class);
    }

    protected function sentenceInFrench(): string
    {
        return 'Contenu généré par une IA (model-x) le 2026-01-02.';
    }
}
