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

namespace TheliaCMS\Tests\Unit\Locale;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use PHPUnit\Framework\TestCase;
use TheliaCMS\TheliaCMS;

/**
 * The core writes its texts under its own domain, the one of the catalogues `translations/openstudio_cms.<locale>.php`;
 * Thelia finds the few texts of the adapter under `TheliaCMS::DOMAIN_NAME` (`I18n/`).
 */
final class TranslationDomainTest extends TestCase
{
    public function testTheCoreDomainIsTheOneOfItsOwnCatalogues(): void
    {
        self::assertSame('openstudio_cms', TranslationDomain::NAME);
    }

    public function testTheAdapterKeepsItsOwnDomainApartFromTheCoreOne(): void
    {
        self::assertSame('theliacms', TheliaCMS::DOMAIN_NAME);
        self::assertNotSame(TheliaCMS::DOMAIN_NAME, TranslationDomain::NAME);
    }
}
