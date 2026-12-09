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

namespace TheliaCMS\Tests\Integration\Locale;

use Thelia\Model\Lang;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Locale\TheliaLanguageIds;

/**
 * `cms_language_id()`, which hands the language switcher of the Thelia back office the id of the language being edited.
 */
final class TheliaLanguageIdsTest extends IntegrationTestCase
{
    public function testTheIdOfALocaleIsTheIdTheShopGivesItsLanguage(): void
    {
        $language = Lang::getDefaultLanguage();

        self::assertSame((int) $language->getId(), (new TheliaLanguageIds())->idOf($language->getLocale()));
    }

    public function testALocaleTheShopDoesNotHaveHasNoId(): void
    {
        self::assertNull((new TheliaLanguageIds())->idOf('xx_XX'));
    }

    public function testItIsRegisteredAsTheFunctionOfTheTemplates(): void
    {
        $functions = (new TheliaLanguageIds())->getFunctions();

        self::assertSame('cms_language_id', $functions[0]->getName());
    }
}
