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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\TagScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\AdminLogQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\CmsTag;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageTagRows;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * CMS > Tags and the tag of a page on Thelia, requested over HTTP by an administrator: the contract of the screen,
 * drawn in the layout of the Thelia back office, and what only this host has (the form of a page, the list of pages).
 */
final class TagScreenTest extends AdminScreenTestCase
{
    use TagScreenContract;

    public function testEachGestureIsLoggedUnderItsAction(): void
    {
        $last = (int) AdminLogQuery::create()->orderById('desc')->findOne()?->getId();
        $this->submitTagName('Recette');
        $tag = $this->tagRows()->findByName('Recette');
        self::assertNotNull($tag);
        $form = $this->screen('/admin/cms/tags/'.$tag->id)->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        $form['page_tag[name]'] = 'Recettes';
        $this->send('POST', $form->getUri(), $form->getPhpValues());
        $screen = $this->screen('/admin/cms/tags');
        $action = '/admin/cms/tags/'.$tag->id.'/delete';
        $token = (string) $screen->filterXPath(\sprintf('//form[@action="%s"]//input[@name="_token"]', $action))->attr('value');
        $this->send('POST', $action, ['_token' => $token]);

        $entries = [];

        foreach (AdminLogQuery::create()->filterById($last, Criteria::GREATER_THAN)->orderById()->find() as $entry) {
            $entries[] = [$entry->getAction(), $entry->getResource(), $entry->getResourceId(), $entry->getMessage()];
        }

        self::assertSame([
            ['CREATE', 'admin.cms.page', (int) $tag->id, 'Tag "Recette" added'],
            ['UPDATE', 'admin.cms.page', (int) $tag->id, 'Tag "Recette" renamed to "Recettes"'],
            ['DELETE', 'admin.cms.page', (int) $tag->id, 'Tag "Recettes" deleted, 0 page(s) detached'],
        ], $entries);
    }

    public function testTheListOfPagesShowsTheColorOfTheTagOfAPage(): void
    {
        $tag = (new CmsTag())->setName('Recette')->setColor('#007040');
        $tag->save();
        $page = $this->createPage('Gratin de pâtes');
        $page->setTagId($tag->getId())->save();

        $badge = $this->screen('/admin/cms/pages?q=Gratin')->filter(\sprintf('[data-testid="cms-page-tag-%d"]', $page->getId()));

        self::assertSame('background-color: #007040; color: #ffffff;', $badge->attr('style'));
    }

    public function testThePageFormOffersTheTagsAndSavesTheOneChosen(): void
    {
        $tag = (new CmsTag())->setName('Recette');
        $tag->save();
        $page = $this->createPage('Gratin de pâtes');

        $form = $this->screen(\sprintf('/admin/cms/pages/%d', $page->getId()))->filter('form[name="cms_page"]')->form();
        $field = $form->get('cms_page[tag]');
        self::assertInstanceOf(ChoiceFormField::class, $field);
        self::assertContains((string) $tag->getId(), $field->availableOptionValues());
        $field->select((string) $tag->getId());

        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));
        CmsPageTableMap::clearInstancePool();
        self::assertSame((int) $tag->getId(), (int) CmsPageQuery::create()->findPk($page->getId())?->getTagId());

        $listing = $this->screen('/admin/cms/pages?q=Gratin');
        self::assertSame('Recette', trim($listing->filter(\sprintf('[data-testid="cms-page-tag-%d"]', $page->getId()))->text('')));
    }

    private function submitTagName(string $name): void
    {
        $form = $this->screen('/admin/cms/tags')->filterXPath('//*[@data-testid="cms-tag-add"]')->form();
        $form['page_tag[name]'] = $name;
        $this->send('POST', $form->getUri(), $form->getPhpValues());
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function lastScreen(): Crawler
    {
        return $this->client->getCrawler();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW],
        ]));
    }

    protected function tagRows(): PageTagRows
    {
        // The adapter itself: the alias of the port is inlined into the services that ask for it.
        return $this->getService(PropelPageTagRows::class);
    }

    protected function pageRows(): PageRows
    {
        return $this->getService(PropelPageRows::class);
    }
}
