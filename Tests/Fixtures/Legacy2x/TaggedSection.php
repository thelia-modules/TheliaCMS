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

use OpenStudio\CmsBundle\Content\PropSchema;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;

/**
 * A section registered by the old tag `thelia_cms.section` (or handed over by a provider tagged `thelia_cms.section_provider`).
 */
final readonly class TaggedSection implements SectionDefinitionInterface
{
    public function __construct(private string $name = 'Legacy:Tagged')
    {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(): string
    {
        return 'Legacy section';
    }

    public function description(): string
    {
        return 'A section of a module written for 2.x.';
    }

    public function schema(): PropSchema
    {
        return new PropSchema([]);
    }

    public function sample(): array
    {
        return [];
    }

    public function normalizeProps(array $props): array
    {
        return [];
    }

    public function render(array $props, string $locale): string
    {
        return '<p>legacy</p>';
    }
}
