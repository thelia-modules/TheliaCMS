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

namespace TheliaCMS\Tests\Fixtures\Legacy2x;

use OpenStudio\CmsBundle\Media\Svg\Optimization\SvgOptimizationLevel;

/**
 * A level registered by the old tag `theliacms.svg_optimization_level`.
 */
final readonly class TaggedSvgLevel implements SvgOptimizationLevel
{
    public const string NAME = 'legacy-2x';

    public function name(): string
    {
        return self::NAME;
    }

    public function label(): string
    {
        return 'Legacy 2x level';
    }

    public function changesRendering(): bool
    {
        return false;
    }

    public function apply(string $svg): string
    {
        return $svg;
    }
}
