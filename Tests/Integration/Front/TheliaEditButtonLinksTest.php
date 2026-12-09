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

namespace TheliaCMS\Tests\Integration\Front;

use OpenStudio\CmsBundle\Front\EditButtonLinks;
use OpenStudio\CmsBundle\Tests\Contract\Front\EditButtonLinksContract;
use Thelia\Model\LangQuery;
use TheliaCMS\Front\TheliaEditButtonLinks;
use TheliaCMS\Page\Admin\EditLanguage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * Where the edit button leads on Thelia: the language is named by its id.
 */
final class TheliaEditButtonLinksTest extends CmsIntegrationTestCase
{
    use EditButtonLinksContract;

    protected function links(): EditButtonLinks
    {
        return $this->getService(TheliaEditButtonLinks::class);
    }

    protected function languageQueryOf(string $locale): array
    {
        $lang = LangQuery::create()->findOneByLocale($locale);
        self::assertNotNull($lang, $locale.' is a language of the test shop.');

        return [EditLanguage::PARAMETER => (string) $lang->getId()];
    }

    protected function twoLocalesOfTheSite(): array
    {
        return ['fr_FR', 'en_US'];
    }
}
