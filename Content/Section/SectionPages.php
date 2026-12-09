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

namespace TheliaCMS\Content\Section;

/** The slugs of the two pages of sections, the same in the toolkit of the theme and in the showcase. */
final class SectionPages
{
    /** The page that lists every section: the category and the name, as the toolkit slugs a page. */
    public const string ALL_SECTIONS = 'cms-all-sections';

    public const string ICONS = 'cms-cms-icons';

    public const string CATEGORY = 'CMS';
}
