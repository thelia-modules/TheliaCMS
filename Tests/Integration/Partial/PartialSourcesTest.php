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

namespace TheliaCMS\Tests\Integration\Partial;

use OpenStudio\CmsBundle\Form\Admin\CmsFormRepository;
use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Tests\Contract\Partial\PartialSourcesContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\Routing\RouterInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Partial\Admin\CatalogueSourceController;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;
use TheliaLibrary\TheliaLibrary;

/**
 * The menu, form and icon sources of the pickers and the render of a block, on Thelia (the guard of its back office),
 * and what only a shop has: the folders and the four catalogue sources.
 */
final class PartialSourcesTest extends AdminScreenTestCase
{
    use PartialSourcesContract;

    /** @var list<string> files written outside the transaction */
    private array $files = [];

    private ?string $token = null;

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function testTheFoldersAndTheFourCatalogueSourcesAreAnsweredByTheShopController(): void
    {
        $router = $this->getService(RouterInterface::class);

        foreach (['folders', 'folders.search', 'products', 'categories', 'contents'] as $source) {
            $route = $router->getRouteCollection()->get('admin.cms.partials.sources.'.$source);

            self::assertNotNull($route, $source);
            self::assertSame(CatalogueSourceController::class, explode('::', (string) $route->getDefault('_controller'))[0], $source);
        }

        $factory = new FixtureFactory($this->getPropelConnection());
        $factory->folder(0, ['title' => 'Source shop folder', 'locale' => $this->locale()]);
        $hidden = $factory->folder(0, ['title' => 'Source shop folder hidden', 'locale' => $this->locale(), 'visible' => 0]);

        $folders = $this->items('folders', []);

        self::assertContains('Source shop folder', array_column($folders, 'name'));
        self::assertNotContains((int) $hidden->getId(), array_column($folders, 'id'), 'Only the online folders are listed.');
        self::assertSame(['id', 'name'], array_keys($folders[0]));

        foreach (['products', 'categories', 'contents', 'folders/search'] as $source) {
            self::assertSame(200, $this->ask('GET', self::SOURCES.$source.'?q=zz')['status'], $source);
        }
    }

    protected function menuWriter(): CmsMenuWriter
    {
        return $this->getService(CmsMenuWriter::class);
    }

    protected function formWriter(): CmsFormWriter
    {
        return $this->getService(CmsFormWriter::class);
    }

    protected function menuRepository(): CmsMenuRepository
    {
        return $this->getService(CmsMenuRepository::class);
    }

    protected function formRepository(): CmsFormRepository
    {
        return $this->getService(CmsFormRepository::class);
    }

    protected function storeLibraryIcon(string $name): void
    {
        $fileName = $name.'-'.bin2hex(random_bytes(6)).'.svg';
        $path = TheliaLibrary::getImageDirectory().$fileName;
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2 2"><path d="M0 0h1v1z"/></svg>');
        $this->files[] = $path;

        $image = new LibraryImage();
        $image->setLocale($this->locale())->setFileName($fileName)->setTitle($fileName);
        $image->save();

        $this->getService(IconNames::class)->assign($image->getId(), $name);
    }

    protected function ask(string $method, string $url, ?array $payload = null, bool $withToken = true): array
    {
        $server = self::XHR;

        if (null !== $payload) {
            $server['CONTENT_TYPE'] = 'application/json';

            if ($withToken) {
                $server['HTTP_X_CSRF_TOKEN'] = $this->token();
            }
        }

        $this->client->request($method, $url, [], [], $server, null === $payload ? null : json_encode($payload, \JSON_THROW_ON_ERROR));
        $response = $this->client->getResponse();

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'type' => $response->headers->get('Content-Type')];
    }

    protected function browseAsAnonymous(): void
    {
        $this->logOut();
    }

    protected function signInHoldingNothing(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([]));
    }

    protected function signInHoldingOnlyTheView(string $resource): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([$resource => [AccessManager::VIEW]]));
    }

    protected function twoPageLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }

    /** The token of the session, read once from a screen the administrator of the host opens. */
    private function token(): string
    {
        return $this->token ??= (string) $this->screen('/admin/cms/menus')->filterXPath('//meta[@name="bo-token"]')->attr('content');
    }
}
