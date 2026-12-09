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
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Partial\Definition\FormPartial;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;
use TheliaLibrary\TheliaLibrary;

/**
 * The JSON of the partial sources (menus, forms, folders, icons) and of the render of one partial, as `main` printed
 * them before the sources moved to the core (ids masked by context). Recorded with `RECORD_ADMIN_BYTES=1`, compared
 * otherwise. Serves lot 6F0.
 */
final class PartialSourcesBytesTest extends AdminScreenTestCase
{
    private const string FIXTURES = __DIR__.'/../../Fixtures/partial-sources/';

    /** @var array<string, int> */
    private array $ids = [];

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function testTheMenuSourceIsPrintedAsBefore(): void
    {
        $this->givenMenus();

        $this->check('menus.json.txt', $this->get('/admin/cms/partials/sources/menus'));
    }

    public function testTheFormSourceIsPrintedAsBefore(): void
    {
        $this->givenForms();

        $this->check('forms.json.txt', $this->get('/admin/cms/partials/sources/forms'));
    }

    public function testTheFolderSourceIsPrintedAsBefore(): void
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $this->ids['folder'] = (int) $factory->folder(0, ['title' => 'Bytes folder', 'locale' => $this->locale()])->getId();
        $this->ids['hidden'] = (int) $factory->folder(0, ['title' => 'Bytes folder hidden', 'locale' => $this->locale(), 'visible' => 0])->getId();

        $this->client->request('GET', '/admin/cms/partials/sources/folders', [], [], self::XHR);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode());
        // The folders of the database before the run are not the fixtures'.
        $rows = array_values(array_filter(json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR), static fn (array $row): bool => str_starts_with($row['name'], 'Bytes')));

        $this->check('folders.json.txt', $this->mask('type='.$response->headers->get('Content-Type')."\n".json_encode($rows, \JSON_UNESCAPED_SLASHES)));
    }

    public function testTheIconSourceIsPrintedAsBefore(): void
    {
        $image = $this->svgImage('<path d="M0 0h1v1z"/>');
        $this->getService(IconNames::class)->assign($image->getId(), 'bytes-icon');

        $this->client->request('GET', '/admin/cms/partials/sources/icons', [], [], self::XHR);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode());
        $rows = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        // The icons of the theme are the theme's: their shape is kept, not their list.
        $theme = array_values(array_filter($rows, static fn (array $row): bool => 'theme' === $row['group']));
        $own = array_values(array_filter($rows, static fn (array $row): bool => 'cms' === $row['group'] && str_starts_with($row['name'], 'cms:bytes-')));
        $out = 'type='.$response->headers->get('Content-Type')."\n"
            .'theme icons: '.(\count($theme) > 0 ? 'some' : 'none').', keys '.implode(',', array_keys($theme[0] ?? []))."\n"
            .'groups: '.implode(',', array_values(array_unique(array_column($rows, 'group'))))."\n"
            .json_encode($own, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        $this->check('icons.json.txt', $out);
    }

    public function testTheRenderOfAPartialIsPrintedAsBefore(): void
    {
        $this->givenForms();
        $out = [];

        foreach ([
            'known' => ['name' => FormPartial::NAME, 'props' => ['form' => $this->ids['form']], 'locale' => $this->locale()],
            'unknown' => ['name' => 'no-such-partial', 'props' => []],
            'missing-prop' => ['name' => FormPartial::NAME, 'props' => []],
            'locale-not-offered' => ['name' => FormPartial::NAME, 'props' => ['form' => $this->ids['form']], 'locale' => 'xx_XX'],
        ] as $name => $payload) {
            $out[] = $name.' '.$this->post('/admin/cms/partials/render', $payload);
        }

        $this->check('render.json.txt', implode("\n\n", $out));
    }

    private function givenMenus(): void
    {
        $writer = $this->getService(CmsMenuWriter::class);
        $repository = $this->getService(CmsMenuRepository::class);

        foreach ($repository->sharedMenus() as $menu) {
            $writer->deleteMenu($menu);
        }

        $other = LangQuery::create()->filterByActive(true)->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->orderByPosition()->findOne();
        self::assertNotNull($other);

        $this->ids['menu'] = $writer->saveMenu(null, $this->locale(), 'bytes-titled', 'Bytes titled');
        $this->ids['elsewhere'] = $writer->saveMenu(null, (string) $other->getLocale(), 'bytes-elsewhere', 'Bytes elsewhere');
        $writer->detach('bytes-titled', (string) $other->getLocale());
        $this->getService(MenuCache::class)->invalidate();
    }

    private function givenForms(): void
    {
        $writer = $this->getService(CmsFormWriter::class);

        foreach ($this->getService(CmsFormRepository::class)->liveForms() as $form) {
            $writer->delete($form);
        }

        $this->ids['form'] = $this->form($writer, 'bytes-contact', 'Bytes contact', $this->locale());
        $this->ids['untitled'] = $this->form($writer, 'bytes-untitled', '', $this->locale());
    }

    private function form(CmsFormWriter $writer, string $code, string $title, string $locale): int
    {
        return $writer->save(null, $locale, new FormSettings(
            code: $code,
            active: true,
            recipients: '',
            storeSubmissions: false,
            retentionDays: 365,
            sendReceipt: false,
            privacyPolicyPageId: null,
            leadEvent: false,
            title: $title,
            description: '',
            submitLabel: '',
            successMessage: '',
            legalNotice: '',
            receiptSubject: '',
            receiptBody: '',
        ));
    }

    private function get(string $url): string
    {
        $this->client->request('GET', $url, [], [], self::XHR);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode(), $url);

        return $this->mask('status='.$response->getStatusCode().' type='.$response->headers->get('Content-Type')."\n".(string) $response->getContent());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(string $url, array $payload): string
    {
        $screen = $this->screen('/admin/cms/menus');
        $token = (string) $screen->filterXPath('//meta[@name="bo-token"]')->attr('content');
        $this->client->request('POST', $url, [], [], [...self::XHR, 'HTTP_X_CSRF_TOKEN' => $token, 'CONTENT_TYPE' => 'application/json'], json_encode($payload, \JSON_THROW_ON_ERROR));
        $response = $this->client->getResponse();

        return $this->mask('status='.$response->getStatusCode().' type='.$response->headers->get('Content-Type')."\n".(string) $response->getContent());
    }

    private function mask(string $answer): string
    {
        foreach ($this->ids as $name => $id) {
            $answer = (string) preg_replace('/("id":)'.$id.'(?![0-9])/', '$1@'.strtoupper($name).'@', $answer);
            $answer = (string) preg_replace('#(/forms/|form\]?=|form%5D=|value=\\\\"|name=\\\\"form\\\\" value=\\\\")'.$id.'(?![0-9])#', '$1@'.strtoupper($name).'@', $answer);
        }

        // The signed stamp of the anti-spam field and the token of a form change on every request.
        $answer = (string) preg_replace('/(name=\\\\"[^"\\\\]*stamp[^"\\\\]*\\\\"[^>]*value=\\\\")[^"\\\\]*/', '$1STAMP', $answer);
        $answer = (string) preg_replace('/(value=\\\\")[0-9a-f.:|-]{20,}(\\\\")/', '$1STAMP$2', $answer);

        return (string) preg_replace('/(_token\\\\?"[^>]*value=\\\\?")[^"\\\\]*/', '$1TOKEN', $answer);
    }

    private function svgImage(string $body): LibraryImage
    {
        $fileName = 'bytes-'.bin2hex(random_bytes(6)).'.svg';
        $path = TheliaLibrary::getImageDirectory().$fileName;
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2 2">'.$body.'</svg>');
        $this->files[] = $path;

        $image = new LibraryImage();
        $image->setLocale($this->locale())->setFileName($fileName)->setTitle($fileName);
        $image->save();

        return $image;
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            if (!is_dir(self::FIXTURES)) {
                mkdir(self::FIXTURES, 0o775, true);
            }

            file_put_contents($file, $actual);
            self::assertNotSame('', $actual, 'recorded');

            return;
        }

        self::assertSame((string) file_get_contents($file), $actual);
    }
}
