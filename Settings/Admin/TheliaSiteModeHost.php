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

namespace TheliaCMS\Settings\Admin;

use OpenStudio\CmsBundle\Settings\Admin\SiteModeHost;
use OpenStudio\CmsBundle\Settings\SiteMode;
use TheliaCMS\Settings\EditorProfileSeeder;
use TheliaCMS\Vitrine\ShowcasePriceDisplay;

/**
 * A shop: the mode is offered, a showcase site shows no price, and its editors work under a profile of Thelia that
 * saving the mode creates.
 */
final readonly class TheliaSiteModeHost implements SiteModeHost
{
    public function __construct(
        private EditorProfileSeeder $editorProfile,
        private ShowcasePriceDisplay $priceDisplay,
    ) {
    }

    public function offersSiteMode(): bool
    {
        return true;
    }

    public function editorProfileExists(): bool
    {
        return $this->editorProfile->exists();
    }

    public function followed(SiteMode $mode): ?string
    {
        // A showcase site shows no price, no cart and no currency (core, theme, SEO).
        $this->priceDisplay->follow($mode);

        // A showcase site is handed to someone who is not an administrator of the shop, so the profile they work
        // under comes with the mode.
        if ($mode->isShowcase() && $this->editorProfile->seed()) {
            return 'The "Editor" profile has been created. Assign it to the people who write the site under Configuration > Administrators.';
        }

        return null;
    }
}
