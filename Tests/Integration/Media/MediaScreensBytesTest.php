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

namespace TheliaCMS\Tests\Integration\Media;

use OpenStudio\CmsBundle\Media\Admin\CmsMediaWriter;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Media\Svg\PreparedSvgStore;
use OpenStudio\CmsBundle\Tests\Support\Mp4Videos;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;
use TheliaLibrary\TheliaLibrary;

/**
 * The HTML of the media screens (list empty and filled with images, an SVG and a video, the sheet of an image and of
 * an icon, the describe screen, the preparation of an SVG, the picker) as `main` printed them before the screens moved
 * to the core (tokens, versions, ids and dates normalised). Recorded with `RECORD_ADMIN_BYTES=1`, compared otherwise.
 * Serves lot 6D2.
 */
final class MediaScreensBytesTest extends AdminScreenTestCase
{
    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    private const string LIST = '/admin/cms/media';

    private const string CLEAN = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>';

    /** @var array<string, int> */
    private array $ids = [];

    /** @var list<string> */
    private array $tokens = [];

    protected function tearDown(): void
    {
        foreach ($this->getService(CmsMediaLibrary::class)->images() as $image) {
            $file = TheliaLibrary::getImageDirectory().$image->fileName;

            if (is_file($file)) {
                unlink($file);
            }
        }

        foreach ($this->tokens as $token) {
            $this->getService(PreparedSvgStore::class)->forget($token);
        }

        parent::tearDown();
    }

    public function testTheEmptyListIsPrintedAsBefore(): void
    {
        $this->check('media-list-empty.html', $this->html(self::LIST));
    }

    public function testTheListWithImagesAnSvgAndAVideoIsPrintedAsBefore(): void
    {
        $this->givenMedia();

        $this->check('media-list.html', $this->html(self::LIST));
        $this->check('media-list-rows.html', $this->html(self::LIST.'?view=list&filter=to-describe'));
    }

    public function testTheSheetsOfAnImageAndOfAnIconArePrintedAsBefore(): void
    {
        $this->givenMedia();

        $this->check('media-edit-image.html', $this->html(self::LIST.'/'.$this->ids['described']));
        $this->check('media-edit-icon.html', $this->html(self::LIST.'/'.$this->ids['icon']));
        $this->check('media-edit-video.html', $this->html(self::LIST.'/'.$this->ids['video']));
    }

    public function testTheDescribeScreenIsPrintedAsBefore(): void
    {
        $this->givenMedia();

        $this->check('media-describe.html', $this->html(self::LIST.'/describe?filter=to-describe'));
    }

    public function testThePreparationOfAnSvgIsPrintedAsBefore(): void
    {
        $this->givenMedia();
        $token = $this->tokenOfTheForm($this->screen(self::LIST), self::LIST);
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-bytes-');
        file_put_contents($path, self::CLEAN);
        $this->client->request('POST', self::LIST.'?edit_language_id='.$this->languageId(), ['_token' => $token], ['files' => [new UploadedFile($path, 'bytes-logo.svg', 'image/svg+xml', null, true)]], self::SAME_SITE);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#/admin/cms/media/svg/([a-f0-9]{32})\?#', $location);
        preg_match('#/svg/([a-f0-9]{32})\?#', $location, $found);
        $this->tokens[] = $found[1];

        $html = $this->html($location);
        $this->check('media-svg-show.html', str_replace($found[1], 'SVGTOKEN', $html));
    }

    public function testThePickerIsPrintedAsBefore(): void
    {
        $this->givenMedia();
        $out = [];

        foreach ([
            'images' => '',
            'all' => '?kind=all',
            'video' => '?kind=video',
            'one' => '?id='.$this->ids['described'],
            'missing' => '?id=999999',
        ] as $name => $query) {
            $this->client->request('GET', self::LIST.'/picker'.$query, [], [], self::XHR);
            $response = $this->client->getResponse();
            $out[] = $name.' status='.$response->getStatusCode().' type='.$response->headers->get('Content-Type')."\n".(string) $response->getContent();
        }

        $this->check('media-picker.json.txt', $this->normalise(implode("\n\n", $out)));
    }

    private function givenMedia(): void
    {
        $this->ids['described'] = $this->image('bytes-described.jpg', 'Bytes described', 'A green armchair', false);
        $this->ids['undescribed'] = $this->image('bytes-undescribed.jpg', 'Bytes undescribed', null, false);
        $this->ids['decorative'] = $this->image('bytes-decorative.jpg', 'Bytes decorative', null, true);
        $this->ids['icon'] = $this->image('bytes-icon.svg', 'Bytes icon', null, true, 'image/svg+xml');
        $this->getService(IconNames::class)->assign($this->ids['icon'], 'bytes-icon');

        $upload = $this->getService(CmsMediaWriter::class)->add([Mp4Videos::small('bytes-video.mp4')], $this->locale());
        self::assertCount(1, $upload->stored);
        $this->ids['video'] = $upload->stored[0]->id;
    }

    private function image(string $file, string $title, ?string $alt, bool $decorative, string $mime = 'image/jpeg'): int
    {
        $image = (new LibraryImage())->setFileName($file)->setWidth(800)->setHeight(600)->setFileSize(1000)->setDecorative($decorative ? 1 : 0);
        $image->setLocale($this->locale())->setTitle($title)->setAlt($alt);
        $image->save();
        $this->getService(CmsMediaLibrary::class)->tag((int) $image->getId());

        return (int) $image->getId();
    }

    private function languageId(): int
    {
        return (int) LangQuery::create()->findOneByLocale($this->locale())?->getId();
    }

    private function html(string $url): string
    {
        $this->screen($url);

        return $this->normalise((string) $this->client->getResponse()->getContent());
    }

    private function normalise(string $html): string
    {
        $html = (string) preg_replace('/(name="[^"]*_token\]?"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="[^"]*_token\]?")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="bo-token" content=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/\?v=[0-9a-f]{12}/', '?v=VERSION', $html);
        $html = (string) preg_replace('/\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d{4}-\d\d-\d\d( \d\d:\d\d(:\d\d)?)?\b/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d\d\/\d\d\/\d{4}( \d\d:\d\d(:\d\d)?)?/', 'DATE', $html);
        $html = $this->asBeforeTheLocale($html);

        // An identifier is masked where the screens print THAT identifier, in the shapes the fixtures hold.
        $names = [];

        foreach ($this->ids as $name => $id) {
            $names[$id] = '@'.strtoupper($name).'@';
        }

        $mask = static fn (array $found): string => $found[1].($names[(int) $found[2]] ?? $found[2]);
        foreach ([
            '#(/admin/cms/media/)(\d+)(?![0-9])#',
            '#(/image-library/)(\d+)(?![0-9])#',
            '#(/video-library/)(\d+)(?=\.mp4)#',
            '#(\\\\/image-library\\\\/)(\d+)(?![0-9])#',
            '#(\\\\/video-library\\\\/)(\d+)(?=\.mp4)#',
            '#(cms-media-[a-z-]*-)(\d+)(?![0-9])#',
            '#((?:[?&]|&amp;)(?:image|id)=)(\d+)(?![0-9])#',
            '#((?:data-(?:id|media-id|image-id)|data-cms-media-id)=")(\d+)(?![0-9])#',
            '#(name="images\[\]" value=")(\d+)(?![0-9])#',
            '#("id":)(\d+)(?![0-9])#',
            '#(images=)([\d,]+)#',
            '#(images%3D)([\d%C]+)#',
        ] as $pattern) {
            $html = (string) preg_replace_callback($pattern, $mask, $html);
        }

        return $this->owned($html);
    }

    /**
     * The one difference lot 6D2 allows: links name the language by its locale where `main` named it by its identifier,
     * written back as `main` wrote it so the fixtures stay the bytes of `main`.
     */
    private function asBeforeTheLocale(string $html): string
    {
        $ids = [];

        foreach (LangQuery::create()->find() as $lang) {
            $ids[(string) $lang->getLocale()] = (int) $lang->getId();
        }

        $html = (string) preg_replace_callback('/edit_locale=([A-Za-z_]+)/', static fn (array $found): string => 'edit_language_id='.($ids[$found[1]] ?? $found[1]), $html);

        return (string) preg_replace_callback('/(name=")edit_locale(" value=")([A-Za-z_]+)"/', static fn (array $found): string => $found[1].'edit_language_id'.$found[2].($ids[$found[3]] ?? $found[3]).'"', $html);
    }

    /**
     * Keeps what the screens print themselves: title, body and main.
     */
    private function owned(string $html): string
    {
        if (!str_contains($html, '<main')) {
            return $html;
        }

        $parts = [];

        foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
            if (1 === preg_match($pattern, $html, $found)) {
                $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
            }
        }

        return implode("\n", $parts);
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            file_put_contents($file, $actual);
            self::assertNotSame('', $actual, 'recorded');

            return;
        }

        self::assertSame(self::withoutTheMarginOfTheLanguageSwitcher(self::withoutTheRequiredClassOfChoiceLabels((string) file_get_contents($file))), self::withoutTheMarginOfTheLanguageSwitcher(self::withoutTheRequiredClassOfChoiceLabels($actual)));
    }
}
