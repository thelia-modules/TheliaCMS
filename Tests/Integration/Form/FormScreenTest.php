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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Tests\Contract\Admin\FormScreenContract;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The screens of the forms on Thelia, in the layout of its back office: the contract of the screens.
 */
final class FormScreenTest extends AdminScreenTestCase
{
    use FormScreenContract;
    use ReadsTheAdminLog;

    public function testTheSwitcherOfTheBackOfficeIsOfferedWhereTheScreenChangesLanguage(): void
    {
        $id = $this->formRows()->addForm(new \OpenStudio\CmsBundle\Form\Storage\FormValues(code: 'screen-contact'), []);
        $this->formRows()->addField($id, 1, new \OpenStudio\CmsBundle\Form\Storage\FieldValues('text', 'name'), []);

        $screen = $this->screen('/admin/cms/forms/'.$id);

        self::assertSame(1, $screen->filter('[data-testid="bo-language-switcher"]')->count(), 'The fields card carries the switcher of the back office.');
    }

    public function testTheSwitcherIsGivenTheLanguageOfTheLocaleAsked(): void
    {
        $other = LangQuery::create()->filterByLocale($this->locale(), \Propel\Runtime\ActiveQuery\Criteria::NOT_EQUAL)->findOne();
        self::assertNotNull($other);
        $id = $this->formRows()->addForm(new \OpenStudio\CmsBundle\Form\Storage\FormValues(code: 'screen-contact'), []);
        $this->formRows()->addField($id, 1, new \OpenStudio\CmsBundle\Form\Storage\FieldValues('text', 'name'), []);

        $screen = $this->screen(\sprintf('/admin/cms/forms/%d?edit_locale=%s', $id, $other->getLocale()));

        $toggle = $screen->filter('[data-testid="bo-language-switcher-toggle"]');
        self::assertSame(1, $toggle->count());
        self::assertStringContainsString(strtolower((string) $other->getCode()), strtolower($toggle->text()));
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

    protected function signInWithAccess(string $resource, AccessLevel $access): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            $resource => [\constant(AccessManager::class.'::'.strtoupper($access->name))],
        ]));
    }

    protected function formRows(): FormRows
    {
        return $this->getService(PropelFormRows::class);
    }

    protected function pageRows(): PageRows
    {
        return $this->getService(PropelPageRows::class);
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, \Propel\Runtime\ActiveQuery\Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}
