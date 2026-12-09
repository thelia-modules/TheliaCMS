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

namespace TheliaCMS\Zone\Admin;

use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Zone\Admin\CompetingHeaderNotice;
use Thelia\Model\ModuleQuery;

/**
 * The module HeaderHighlights draws a banner in the place of the header zone: while it is active, the zone screen says so.
 */
final readonly class HeaderHighlightsNotice implements CompetingHeaderNotice
{
    /** The code of the module whose banner the zone replaces. */
    private const string HEADER_HIGHLIGHTS = 'HeaderHighlights';

    public function __construct(
        private AdminControllerSupport $support,
    ) {
    }

    public function note(): ?string
    {
        if (0 === ModuleQuery::create()->filterByCode(self::HEADER_HIGHLIGHTS)->filterByActivate(1)->count()) {
            return null;
        }

        return $this->support->translate('The module HeaderHighlights is active and draws in the same place. Once the zone is published, empty its highlights or deactivate the module, or the header shows both.');
    }
}
