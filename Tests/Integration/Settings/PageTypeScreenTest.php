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

use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageTypeScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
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
