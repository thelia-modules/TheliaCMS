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

namespace TheliaCMS\Tests\Integration\Security;

use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Page\SavedDraft;

/**
 * Free HTML in a page (an iframe, essentially) takes the right to custom
 * code on top of the right to the pages: whoever only writes pages has it
 * filtered out, as everything else outside the allow list.
 */
final class FreeHtmlRightTest extends CmsIntegrationTestCase
{
    use SignsInThroughTheSession;

    private const string IFRAME = '<iframe src="https://example.com/map"></iframe>';

    private const array PAGES = [AccessLevel::View, AccessLevel::Create, AccessLevel::Update, AccessLevel::Delete];

    protected function setUp(): void
    {
        parent::setUp();

        $this->startSessions();
    }

    protected function tearDown(): void
    {
        $this->endSessions();

        parent::tearDown();
    }

    public function testTheRightToThePagesAloneFiltersFreeHtmlOut(): void
    {
        $this->signInWith([CmsResources::PAGE => self::PAGES]);

        self::assertSame(0, substr_count($this->descriptionSaved(), '<iframe'), 'Neither the summary nor the description keeps it.');
    }

    public function testTheRightToCustomCodeOnTopKeepsIt(): void
    {
        $this->signInWith([CmsResources::PAGE => self::PAGES, CmsResources::CUSTOM_CODE => [AccessLevel::View, AccessLevel::Update]]);

        self::assertSame(2, substr_count($this->descriptionSaved(), '<iframe'), 'The summary and the description keep it.');
    }

    private function descriptionSaved(): string
    {
        $locale = $this->locale();
        $page = $this->createPage('Plan d’accès', $locale);
        $page->setLocale($locale)->setDescription('<p>Venir.</p>'.self::IFRAME)->setChapo('<p>Plan.</p>'.self::IFRAME);

        SavedDraft::of($this->writer(), $page, $locale, new PageDraft(title: 'Plan d’accès'));

        $fresh = CmsPageQuery::create()->findPk($page->getId()) ?? throw new \LogicException('The page exists.');

        return $fresh->setLocale($locale)->getDescription().$fresh->getChapo();
    }
}
