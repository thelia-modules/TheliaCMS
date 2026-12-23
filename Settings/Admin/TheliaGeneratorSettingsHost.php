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

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Core\Security\Resource\AdminResources;

/**
 * The generator of the shop: the AI layer of Thelia, whose settings are the AI settings of the back office.
 */
final readonly class TheliaGeneratorSettingsHost implements GeneratorSettingsHost
{
    public function __construct(
        private AiAvailabilityNotice $notice,
        private UrlGeneratorInterface $urls,
        private AdministratorAccess $access,
    ) {
    }

    public function hasGenerator(): bool
    {
        return true;
    }

    public function unavailableReasons(): array
    {
        return $this->notice->reasons();
    }

    public function settingsAddress(): ?string
    {
        if (!$this->access->isGranted(AdminResources::AI, AccessLevel::View)) {
            return null;
        }

        return $this->urls->generate('admin.configuration.ai.usages.default');
    }
}
