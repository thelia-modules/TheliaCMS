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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageTypeScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\DealerStores;
use TheliaCMS\Catalogue\PropelItemTemplateRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\Form\ReadsTheAdminLog;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * CMS > Settings > Page types on Thelia, in the layout of its back office: the contract of the screen, and what is this
 * host's own: the model opens on the content editor, and the language of a link written before the screen moved
 * (`edit_language_id`) is still read. The fields and the model of a type through the generator stay in
 * `PageTemplateScreenTest`.
 */
final class PageTypeScreenTest extends AdminScreenTestCase
{
    use PageTypeScreenContract;
    use ReadsTheAdminLog;

    public function testTheModelOpensOnItsContentEditorInTheLanguageBeingEdited(): void
    {
        $this->typeWriter()->add('recipe');
        [, $other] = $this->twoLocales();

        $action = self::TYPES.'/recipe/model?edit_locale='.$other;
        $token = (string) $this->openScreen(self::TYPES.'/recipe?edit_locale='.$other)->filterXPath('//form[starts-with(@action, "'.self::TYPES.'/recipe/model")]//input[@name="_token"]')->attr('value');

        self::assertSame(302, $this->sendRequest('POST', $action, ['_token' => $token]));

        $model = $this->typeRepository()->modelOf('recipe');
        self::assertNotNull($model);
        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $model->id, $other), $this->lastLocation());

        $card = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-model-content"]');
        self::assertSame(1, $card->count(), 'The model card links to the content editor.');
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d/content?edit_locale=', $model->id), (string) $card->attr('href'));
    }

    public function testALinkWrittenBeforeTheScreenMovedStillNamesTheLanguageByItsId(): void
    {
        [, $other] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        $lang = LangQuery::create()->findOneByLocale($other);
        self::assertNotNull($lang);

        $form = $this->openScreen(self::TYPES.'/recipe?edit_language_id='.$lang->getId())->filterXPath('//*[@data-testid="cms-page-type-save"]')->form();

        self::assertStringContainsString('edit_locale='.$other, $form->getUri(), 'The language of the old link is the one edited.');
    }

    public function testTheLinksAndTheSwitcherOfTheEditScreenCarryTheLanguageBeingEdited(): void
    {
        [, $other] = $this->twoLocales();
        $this->typeWriter()->add('recipe');

        $screen = $this->openScreen(self::TYPES.'/recipe?edit_locale='.$other);

        self::assertStringContainsString('edit_locale='.$other, (string) $screen->filterXPath('//a[contains(@href, "/settings/page-types")][contains(., "Back")]|//main//a[contains(@href, "page-types?edit_locale")]')->first()->attr('href'));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="bo-language-switcher"]')->count(), 'The switcher of the back office.');
    }

    /** Only a shop has items: the contract knows the refusal for the pages alone. */
    public function testATypeAnItemOfTheShopFollowsIsKeptAndTheItemsAreCounted(): void
    {
        $this->typeWriter()->add('recipe');
        $templates = new PropelItemTemplateRows();
        $templates->assign('product', 900001, 'recipe');
        $templates->assign('category', 900001, 'recipe');

        self::assertSame(302, $this->deleteType('recipe'));

        self::assertTrue($this->typeRepository()->exists('recipe'));
        $alert = $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->text('');
        self::assertStringContainsString('0 page(s)', $alert);
        self::assertStringContainsString('2 item(s) of the shop', $alert);
    }

    /** Only a shop has items a template can be opened to. */
    public function testATemplateIsOpenedToTheItemsOfTheShop(): void
    {
        $this->typeWriter()->add('recipe');
        $form = $this->settingsOf('recipe');
        self::assertSame(['page'], $form->getPhpValues()['page_type_edit']['appliesTo'] ?? null, 'Pages only until someone ticks another.');

        self::assertSame(302, $this->submitKinds('recipe', ['page', 'product', 'folder']));
        self::assertSame(['page', 'product', 'folder'], $this->typeRepository()->details('recipe')->targets()->toArray());
        self::assertSame(['page', 'product', 'folder'], array_values($this->settingsOf('recipe')->getPhpValues()['page_type_edit']['appliesTo'] ?? []));

        self::assertSame(200, $this->submitKinds('recipe', []), 'Nothing ticked is refused.');
        self::assertStringContainsString('Tick at least one', $this->lastScreen()->filterXPath('//*[@data-testid="cms-page-type-applies-to"]')->text(''));
        self::assertSame(['page', 'product', 'folder'], $this->typeRepository()->details('recipe')->targets()->toArray());

        $this->openScreen(self::TYPES.'/default');
        self::assertSame(0, $this->lastScreen()->filterXPath('//*[@data-testid="cms-page-type-applies-to"]')->count(), 'The default type is opened to nothing else.');
    }

    public function testTheStoresAreOfferedWithTheirModuleOnlyAndStayTickedWithoutIt(): void
    {
        self::assertFalse(DealerStores::available(), 'The shop of the tests has no store.');
        $this->typeWriter()->add('recipe');
        $this->typeWriter()->applyTo('recipe', PageTypeTargets::fromArray(['page', 'dealer']));

        $offered = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-applies-to"]//input[@type="checkbox"]')->extract(['value']);
        self::assertSame(['page', 'product', 'category', 'content', 'folder'], $offered);

        self::assertSame(302, $this->submitKinds('recipe', ['product']));
        self::assertSame(['product', 'dealer'], $this->typeRepository()->details('recipe')->targets()->toArray());
    }

    public function testATemplateThatDoesNotApplyToPagesIsNotOfferedToANewPage(): void
    {
        $this->typeWriter()->add('sheet');
        $this->typeWriter()->describe('sheet', $this->twoLocales()[0], 'Fiche', null, new Brief('Une fiche.'));
        $this->typeWriter()->add('recipe');
        $held = $this->createPage('Garde son gabarit');
        $held->setPageType('sheet')->save();
        $from = '//*[@data-testid="cms-pages-from-type"]//option[@value="sheet"]';
        $choice = '//select[contains(@name, "[pageType]")]//option[@value="sheet"]';
        self::assertSame(1, $this->openScreen('/admin/cms/pages')->filterXPath($from)->count());
        self::assertSame(1, $this->openScreen('/admin/cms/pages/new')->filterXPath($choice)->count());

        $this->typeWriter()->applyTo('sheet', PageTypeTargets::fromArray(['product']));

        $list = $this->openScreen('/admin/cms/pages');
        self::assertSame(0, $list->filterXPath($from)->count());
        self::assertSame(0, $this->openScreen('/admin/cms/pages/new?page_type=sheet')->filterXPath($choice)->count());
        self::assertSame(404, $this->sendRequest('POST', '/admin/cms/pages/from-type', ['_token' => $this->tokenOfTheScripts($list), 'page_type' => 'sheet', 'title' => 'Une fiche']));
        self::assertSame(1, $this->openScreen('/admin/cms/pages/'.$held->getId())->filterXPath($choice.'[@selected]')->count(), 'The page that has it keeps it.');
    }

    private function settingsOf(string $code): Form
    {
        return $this->openScreen(self::TYPES.'/'.$code)->filterXPath('//*[@data-testid="cms-page-type-save"]')->form();
    }

    /** @param list<string> $kinds */
    private function submitKinds(string $code, array $kinds): int
    {
        $form = $this->settingsOf($code);
        $values = $form->getPhpValues();
        unset($values['page_type_edit']['appliesTo']);

        if ([] !== $kinds) {
            $values['page_type_edit']['appliesTo'] = $kinds;
        }

        return $this->sendRequest('POST', $form->getUri(), $values);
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

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function signInAsViewerOfTheSettings(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::SETTINGS => [AccessManager::VIEW],
        ]));
    }

    protected function pageRows(): PageRows
    {
        return $this->getService(PropelPageRows::class);
    }

    protected function typeRepository(): PageTypeRepository
    {
        return $this->getService(PageTypeRepository::class);
    }

    protected function typeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}
