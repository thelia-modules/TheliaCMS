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

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Document\PageDocument;
use OpenStudio\CmsBundle\Page\Document\PageDocumentRepository;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Contract\Admin\LinkedPagesScreenContract;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageDocumentScreenContract;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\AdminQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Http\Admin\TheliaAdminAssets;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\Document\PropelPageDocuments;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaCMS\Tests\Support\TheliaLocalFiles;
use TheliaLibrary\TheliaLibrary;

/**
 * The page screens on Thelia, requested over HTTP by an administrator: the contracts of the list, the settings, the
 * bin, the bulk actions, the documents and the drawers of the pages behind a number, drawn in the layout of the Thelia
 * back office, and what only this host has (the link to the content editor, the links of the screens not moved yet).
 */
final class PageScreenTest extends AdminScreenTestCase
{
    use LinkedPagesScreenContract;
    use PageDocumentScreenContract;
    use PageScreenContract;

    protected function tearDown(): void
    {
        $storage = TheliaLocalFiles::documents();

        foreach ($this->getPropelConnection()->query('SELECT file FROM cms_page_document')->fetchAll(\PDO::FETCH_COLUMN) as $file) {
            $storage->delete((string) $file);
        }

        // The rollback takes back the rows of the library, not the files an intake stored.
        foreach ($this->getService(CmsMediaLibrary::class)->images() as $image) {
            $file = TheliaLibrary::getImageDirectory().$image->fileName;

            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function testTheLinksOfTheListLeadToTheContentEditorOfThisHost(): void
    {
        $page = $this->createPage('Un contenu');

        $screen = $this->screen('/admin/cms/pages');

        self::assertSame(1, $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]//a[contains(@href, "/admin/cms/pages/%1$d/content")]', $page->getId()))->count(), 'The content editor is served here: the row links to it.');
    }

    public function testALinkOfTheOldParameterStillOpensTheLanguageItNames(): void
    {
        $other = LangQuery::create()->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);
        $page = $this->createPage('Ancien lien');

        $screen = $this->screen(\sprintf('/admin/cms/pages/%d?edit_language_id=%d', $page->getId(), $other->getId()));

        self::assertStringContainsString('edit_locale='.$other->getLocale(), (string) $screen->filterXPath('//*[@data-testid="cms-page-back-to-list"]')->attr('href'), 'The screen carries the language by its locale from there on.');
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function sendFiles(string $url, array $parameters, array $files, array $server): int
    {
        $this->client->request('POST', $url, $parameters, [] === $files ? [] : ['files' => $files], $server);

        return $this->client->getResponse()->getStatusCode();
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

    protected function lastBody(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW],
        ]));
    }

    protected function signInAsEditorOfPagesWhoMayNotDelete(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE],
            CmsResources::PAGE_PUBLISH => [AccessManager::VIEW, AccessManager::UPDATE],
        ]));
    }

    protected function signInAsEditorOfPagesWhoMayNotPublish(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE],
            // Split from the pages, a profile that only read them has VIEW here.
            CmsResources::PAGE_PUBLISH => [AccessManager::VIEW],
        ]));
    }

    protected function signInAsEditorOfPagesWhoMayNotAddMedia(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE],
            CmsResources::MEDIA => [AccessManager::VIEW],
        ]));
    }

    protected function signInAsEditorOfPages(): int
    {
        $editor = (new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE],
        ]);
        $this->logInAs($editor);

        return (int) $editor->getId();
    }

    protected function pageContentRows(): PageContentRows
    {
        return new PropelPageContentRows();
    }

    protected function sendFormWithFiles(string $url, array $parameters, array $files): int
    {
        $this->client->request('POST', $url, $parameters, $files, self::SAME_SITE);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function datePageCreation(int $page, string $at): void
    {
        $this->getPropelConnection()->prepare('UPDATE cms_page SET created_at = ? WHERE id = ?')->execute([$at, $page]);
        $this->forgetThePages();
    }

    protected function datePageLastChange(int $page, string $at): void
    {
        $this->getPropelConnection()->prepare('UPDATE cms_page SET updated_at = ? WHERE id = ?')->execute([$at, $page]);
        $this->getPropelConnection()->prepare('UPDATE cms_page_content SET updated_at = ? WHERE page_id = ?')->execute(['2000-01-01 00:00:00', $page]);
        $this->forgetThePages();
    }

    protected function datePageDeletion(int $page, string $at): void
    {
        $this->getPropelConnection()->prepare('UPDATE cms_page SET deleted_at = ? WHERE id = ?')->execute([$at, $page]);
        $this->forgetThePages();
    }

    protected function givenAnAccountNamed(string $firstName, string $lastName): int
    {
        return (int) (new FixtureFactory($this->getPropelConnection()))->admin(['firstname' => $firstName, 'lastname' => $lastName])->getId();
    }

    protected function pageLastChangedBy(int $page, int $account): void
    {
        $this->getPropelConnection()->prepare('UPDATE cms_page SET updated_by = ? WHERE id = ?')->execute([$account, $page]);
        $this->forgetThePages();
    }

    protected function removeTheAccount(int $account): void
    {
        AdminQuery::create()->findPk($account)?->delete();
    }

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    protected function settingStore(): SettingStore
    {
        return $this->getService(ModuleConfigSettingStore::class);
    }

    protected function say(string $message, array $parameters = []): string
    {
        return $this->getService(TranslatorInterface::class)->trans($message, $parameters, TranslationDomain::NAME);
    }

    protected function pageRows(): PageRows
    {
        return $this->getService(PropelPageRows::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->getService(CmsPageAdminRepository::class);
    }

    protected function pageTags(): PageTagWriter
    {
        return $this->getService(PageTagWriter::class);
    }

    protected function scriptVersion(string $path): string
    {
        $this->screen('/admin/cms/tags');

        // The adapter itself: the alias of the port is inlined into the services that ask for it.
        return $this->getService(TheliaAdminAssets::class)->version($path);
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }

    protected function documentsOf(int $pageId, string $locale): array
    {
        return (new PageDocumentRepository(new PropelPageDocuments(), new PropelPageRows()))->forPage($pageId, $locale);
    }

    protected function documentFileExists(PageDocument $document): bool
    {
        return is_file(TheliaLocalFiles::documents()->path($document->file));
    }

    protected function deleteTheFileOf(PageDocument $document): void
    {
        TheliaLocalFiles::documents()->delete($document->file);
    }

    /** What was written in SQL behind the instance pool would be handed back as it was. */
    private function forgetThePages(): void
    {
        CmsPageTableMap::clearInstancePool();
        CmsPageContentTableMap::clearInstancePool();
    }
}
