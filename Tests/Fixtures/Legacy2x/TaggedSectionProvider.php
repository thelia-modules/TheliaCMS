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

use OpenStudio\CmsBundle\Content\SectionProviderInterface;

/**
 * A provider registered by the old tag `thelia_cms.section_provider`.
 */
final readonly class TaggedSectionProvider implements SectionProviderInterface
{
    public const string SECTION = 'Legacy:Provided';

    public function sections(): iterable
    {
        yield new TaggedSection(self::SECTION);
    }
}
