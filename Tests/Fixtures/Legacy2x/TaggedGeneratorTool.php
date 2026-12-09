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

use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorToolInterface;

/**
 * A tool of the generator registered by the old tag `thelia_cms.generator_tool`.
 */
final readonly class TaggedGeneratorTool implements GeneratorToolInterface
{
    public const string NAME = 'legacy_2x_tool';

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'A tool of a module written for 2.x.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
    }

    public function run(array $input, GenerationRequest $request): string
    {
        return 'legacy';
    }
}
