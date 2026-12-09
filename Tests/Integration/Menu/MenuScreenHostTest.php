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

namespace TheliaCMS\Tests\Integration\Menu;

use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * What the menu screens do on Thelia that no other host does: the four kinds of the catalogue offered (their saving stays
 * in `CatalogueMenuEntryScreenTest`), the link of a screen not yet migrated still read, the flag of a language.
 */
final class MenuScreenHostTest extends AdminScreenTestCase
{
    public function testEverySourceOfTheCatalogueExistsSoEveryKindIsOffered(): void
    {
        $menu = $this->getService(CmsMenuWriter::class)->saveMenu(null, $this->locale(), 'host-kinds', 'Kinds');

        $options = $this->screen('/admin/cms/menus/'.$menu)->filter('select[name="cms_menu_item[targetType]"] option')->each(static fn ($option): string => (string) $option->attr('value'));

        self::assertSame(['page', 'content', 'folder', 'category', 'product', 'url', 'none'], $options);
    }

    public function testTheLanguageIsStillReadFromTheIdentifierOfAnOlderLink(): void
    {
        $other = LangQuery::create()->filterByActive(true)->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->findOne();
        self::assertNotNull($other);

        $list = $this->screen('/admin/cms/menus?edit_language_id='.$other->getId());

        self::assertStringContainsString('edit_locale='.$other->getLocale(), (string) $list->filter('a[href*="/menus/new"]')->first()->attr('href'));
    }

    public function testALanguageWithAMenuOfItsOwnShowsItsFlag(): void
    {
        $other = LangQuery::create()->filterByActive(true)->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->findOne();
        self::assertNotNull($other);
        $writer = $this->getService(CmsMenuWriter::class);
        $menu = $writer->saveMenu(null, $this->locale(), 'host-flag', 'Flag');
        $writer->detach('host-flag', (string) $other->getLocale());

        $badge = $this->screen('/admin/cms/menus')->filter(\sprintf('[data-testid="cms-menu-locale-%d-%s"]', $menu, $other->getLocale()));

        self::assertSame(1, $badge->filter('img[src*="svgFlags/'.$other->getCode().'"]')->count());
        self::assertSame(strtoupper((string) $other->getCode()), trim($badge->text()));
    }
}
