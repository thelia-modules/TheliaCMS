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

namespace TheliaCMS\Tests\Integration\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Media\MediaOrder;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaServingContract;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaVariantsContract;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use Propel\Runtime\Propel;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Media\Library\TheliaMediaLibrary;
use TheliaLibrary\Service\LibraryImageService;
use TheliaLibrary\TheliaLibrary;

/**
 * The variants and the delivery of the files of the media library on
 * TheliaLibrary: every request goes through the kernel of the host, its
 * listeners included. The files go onto the disk, which no rollback takes
 * back: the originals in the directory of the library, the variants under
 * `public/image-library/{id}`. The test removes those it caused.
 *
 * The allowed-variants policy of the host is no part of the contract: the
 * suite runs without one (the container holds no `thelia_library.allowed_variants`
 * parameter, and every grid of sizes is served).
 *
 * Environment variable `SABOTAGE` (var/measure/sabotage-variants-d1.py) alters
 * the answers or the disk for the length of one run, to see each case fail.
 */
final class TheliaMediaVariantsTest extends IntegrationTestCase
{
    use MediaServingContract;
    use MediaVariantsContract;

    /** @var list<string> the files of the directory of the library before the test */
    private array $filesBefore = [];

    /** @var list<string> the folders of variants before the test */
    private array $variantFoldersBefore = [];

    private ?TheliaMediaLibrary $library = null;

    private ?\Closure $sabotage = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesBefore = $this->storedFiles();
        $this->variantFoldersBefore = $this->variantFolders();

        $name = getenv('SABOTAGE');

        if (\is_string($name) && '' !== $name) {
            $this->sabotage = $this->sabotageNamed($name);
            $this->dispatcher()->addListener('kernel.response', $this->sabotage, -1000);
        }
    }

    protected function tearDown(): void
    {
        if (null !== $this->sabotage) {
            $this->dispatcher()->removeListener('kernel.response', $this->sabotage);
        }

        foreach (array_diff($this->storedFiles(), $this->filesBefore) as $file) {
            unlink(TheliaLibrary::getImageDirectory().$file);
        }

        foreach (array_diff($this->variantFolders(), $this->variantFoldersBefore) as $folder) {
            $this->removeTree($this->variantRoot().'/'.$folder);
        }

        parent::tearDown();
    }

    protected function library(): MediaLibrary
    {
        if (null === $this->library) {
            $this->library = new TheliaMediaLibrary($this->getService(LibraryImageService::class));
        }

        return 'replace-keeps-variants' === getenv('SABOTAGE') || 'delete-keeps-variants' === getenv('SABOTAGE') || 'replace-keeps-old-file' === getenv('SABOTAGE') || 'delete-keeps-file' === getenv('SABOTAGE')
            ? $this->saboteurOfTheLibrary($this->library)
            : $this->library;
    }

    protected function respond(string $path): Response
    {
        $this->beforeTheRequest($path);

        $response = self::$kernel->handle(Request::create('http://localhost'.$path), HttpKernelInterface::MAIN_REQUEST, true);

        // Headers the host sets after every listener of `kernel.response`.
        if ('drop-nosniff' === getenv('SABOTAGE')) {
            $response->headers->remove('X-Content-Type-Options');
        }

        if ('cache-no-store' === getenv('SABOTAGE')) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        if ($response instanceof BinaryFileResponse) {
            $plain = new Response((string) file_get_contents($response->getFile()->getPathname()), $response->getStatusCode());
            $plain->headers->replace($response->headers->all());

            return $plain;
        }

        return $response;
    }

    /**
     * The variants of the library sit beside the front controller, as plain files the web
     * server serves by itself next time: one file per variant, below a folder of the image.
     */
    protected function storedVariants(int $record): array
    {
        $folder = $this->variantRoot().'/'.$record;

        if (!is_dir($folder)) {
            return [];
        }

        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $found[] = substr($file->getPathname(), \strlen($folder) + 1);
            }
        }

        sort($found);

        return $found;
    }

    protected function replaceStoredVariants(int $record, string $bytes): void
    {
        foreach ($this->storedVariants($record) as $variant) {
            file_put_contents($this->variantRoot().'/'.$record.'/'.$variant, $bytes);
        }
    }

    protected function withoutFile(int $record): void
    {
        Propel::getConnection('TheliaMain')
            ->prepare('UPDATE library_image SET file_name = NULL WHERE id = :id')
            ->execute(['id' => $record]);
    }

    /** @return list<string> */
    private function storedFiles(): array
    {
        $directory = TheliaLibrary::getImageDirectory();

        return is_dir($directory) ? array_values(array_diff(scandir($directory) ?: [], ['.', '..'])) : [];
    }

    /** @return list<string> */
    private function variantFolders(): array
    {
        return is_dir($this->variantRoot()) ? array_values(array_diff(scandir($this->variantRoot()) ?: [], ['.', '..'])) : [];
    }

    private function variantRoot(): string
    {
        return self::getContainer()->getParameter('kernel.project_dir').'/public/image-library';
    }

    private function removeTree(string $folder): void
    {
        foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $entry) {
            is_dir($folder.'/'.$entry) ? $this->removeTree($folder.'/'.$entry) : unlink($folder.'/'.$entry);
        }

        rmdir($folder);
    }

    private function dispatcher(): EventDispatcherInterface
    {
        return $this->getService(EventDispatcherInterface::class);
    }

    /** The image id in `/image-library/{id}/…` or `/video-library/{id}.mp4`, 0 when there is none. */
    private function idIn(string $path): int
    {
        return 1 === preg_match('#^/(?:image|video)-library/(\d+)#', $path, $found) ? (int) $found[1] : 0;
    }

    private function beforeTheRequest(string $path): void
    {
        $id = $this->idIn($path);

        if (0 === $id || false === getenv('SABOTAGE')) {
            return;
        }

        $record = $this->library()->find($id);

        switch (getenv('SABOTAGE')) {
            case 'not-from-the-store':
                foreach ($this->storedVariants($id) as $variant) {
                    unlink($this->variantRoot().'/'.$id.'/'.$variant);
                }

                break;
            case 'source-swapped':
                if ($record instanceof MediaRecord && null !== $record->fileName && !$record->isVideo() && !$record->isSvg()) {
                    file_put_contents(TheliaLibrary::getImageDirectory().$record->fileName, MediaFiles::rasterBytes('png', 10, 10));
                }

                break;
            case 'drawing-source-changed':
                if ($record instanceof MediaRecord && $record->isSvg() && null !== $record->fileName) {
                    file_put_contents(TheliaLibrary::getImageDirectory().$record->fileName, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 5 5"><circle r="1"/></svg>');
                }

                break;
            case 'video-source-changed':
                if ($record instanceof MediaRecord && $record->isVideo() && null !== $record->fileName) {
                    file_put_contents(TheliaLibrary::getImageDirectory().$record->fileName, 'not the same bytes');
                }

                break;
            case 'variant-not-stored':
                // Every request is served as if it were the hundred-and-first.
                foreach ($this->storedVariants($id) as $variant) {
                    unlink($this->variantRoot().'/'.$id.'/'.$variant);
                }

                break;
        }
    }

    /** Alters the answer, or the disk behind it, for one run: the name is the mutation. */
    private function sabotageNamed(string $name): \Closure
    {
        $root = $this->variantRoot();

        return function (ResponseEvent $event) use ($name, $root): void {
            $response = $event->getResponse();
            $path = $event->getRequest()->getPathInfo();
            $status = $response->getStatusCode();
            $type = (string) $response->headers->get('Content-Type');
            $body = static fn (Response $answer): string => $answer instanceof BinaryFileResponse ? (string) file_get_contents($answer->getFile()->getPathname()) : (string) $answer->getContent();
            $replace = static function (string $content, string $contentType) use ($event, $response): void {
                $new = new Response($content, 200, ['Content-Type' => $contentType]);
                foreach (['Last-Modified', 'Cache-Control', 'ETag', 'X-Content-Type-Options', 'Content-Security-Policy'] as $header) {
                    if ($response->headers->has($header)) {
                        $new->headers->set($header, (string) $response->headers->get($header));
                    }
                }
                $event->setResponse($new);
            };
            $id = 1 === preg_match('#^/image-library/(\d+)/#', $path, $found) ? (int) $found[1] : 0;
            $served = 200 === $status;

            switch ($name) {
                case 'drop-nosniff':
                    $response->headers->remove('X-Content-Type-Options');
                    break;
                case 'drop-csp':
                    $response->headers->remove('Content-Security-Policy');
                    break;
                case 'csp-everywhere':
                    $response->headers->set('Content-Security-Policy', 'sandbox');
                    break;
                case 'csp-not-sandbox':
                    if ($response->headers->has('Content-Security-Policy')) {
                        $response->headers->set('Content-Security-Policy', "default-src 'none'");
                    }
                    break;
                case 'type-octet-stream':
                    if ($served) {
                        $response->headers->set('Content-Type', 'application/octet-stream');
                    }
                    break;
                case 'svg-as-html':
                    if ($served && str_contains($type, 'svg')) {
                        $response->headers->set('Content-Type', 'text/html');
                    }
                    break;
                case 'video-as-image':
                    if ($served && str_contains($type, 'video')) {
                        $response->headers->set('Content-Type', 'image/mp4');
                    }
                    break;
                case 'jpeg-as-png':
                    if ($served && 'image/jpeg' === $type) {
                        $response->headers->set('Content-Type', 'image/png');
                    }
                    break;
                case 'drop-validators':
                    $response->headers->remove('Last-Modified');
                    $response->headers->remove('ETag');
                    break;
                case 'validator-moves':
                    if ($served) {
                        $response->headers->set('Last-Modified', gmdate('D, d M Y H:i:s', time() + random_int(1, 100000)).' GMT');
                    }
                    break;
                case 'etag-moves':
                    if ($served) {
                        $response->headers->set('ETag', '"'.bin2hex(random_bytes(4)).'"');
                    }
                    break;
                case 'not-found-served':
                    if (404 === $status) {
                        $event->setResponse(new Response(MediaFiles::rasterBytes('png', 4, 3), 200, ['Content-Type' => 'image/png']));
                    }
                    break;
                case 'not-found-is-bad-request':
                    if (404 === $status && ($id > 0 || str_starts_with($path, '/video-library/'))) {
                        $response->setStatusCode(400);
                    }
                    break;
                case 'refusal-served':
                    if (400 === $status) {
                        $event->setResponse(new Response(MediaFiles::rasterBytes('png', 200, 150), 200, ['Content-Type' => 'image/png']));
                    }
                    break;
                case 'refusal-is-not-found':
                    if (400 === $status) {
                        $response->setStatusCode(404);
                    }
                    break;
                case 'served-is-refused':
                    if ($served && $id > 0 && !str_contains($path, '/full/max/0/default.')) {
                        $response->setStatusCode(400);
                    }
                    break;
                case 'drawing-refused':
                    if ($served && str_ends_with($path, '.svg')) {
                        $response->setStatusCode(400);
                    }
                    break;
                case 'drawing-in-other-formats-served':
                    if (400 === $status && 1 === preg_match('#\.(png|jpg|jpeg|gif|webp)$#', $path)) {
                        $event->setResponse(new Response(MediaFiles::rasterBytes('png', 4, 3), 200, ['Content-Type' => 'image/png']));
                    }
                    break;
                case 'raster-as-svg-served':
                    if (400 === $status && str_ends_with($path, '.svg')) {
                        $event->setResponse(new Response(MediaFiles::rasterBytes('png', 4, 3), 200, ['Content-Type' => 'image/svg+xml']));
                    }
                    break;
                case 'corrupt-picture':
                    if ($served && str_starts_with($type, 'image/') && !str_contains($type, 'svg')) {
                        $replace(substr($body($response), 0, 20), $type);
                    }
                    break;
                case 'drawing-body-altered':
                    if ($served && str_contains($type, 'svg')) {
                        $replace($body($response).'<!-- altered -->', $type);
                    }
                    break;
                case 'video-body-altered':
                    if ($served && str_contains($type, 'video')) {
                        $replace($body($response).'x', $type);
                    }
                    break;
                case 'picture-1x1':
                    if ($served && str_starts_with($type, 'image/') && !str_contains($type, 'svg')) {
                        $replace(MediaFiles::rasterBytes('png', 1, 1), 'image/png');
                    }
                    break;
                case 'region-ignored':
                    if ($served && 1 === preg_match('#^/image-library/\d+/(?!full/|square/)#', $path)) {
                        $replace(MediaFiles::rasterBytes('png', 200, 150), 'image/png');
                    }
                    break;
                case 'square-ignored':
                    if ($served && str_contains($path, '/square/')) {
                        $replace(MediaFiles::rasterBytes('png', 40, 30), 'image/png');
                    }
                    break;
                case 'size-ignored':
                    if ($served && 1 === preg_match('#^/image-library/\d+/[^/]+/(?!max/)#', $path) && !str_ends_with($path, '.svg')) {
                        $replace(MediaFiles::rasterBytes('png', 200, 150), 'image/png');
                    }
                    break;
                case 'rotation-ignored':
                    if ($served && 1 === preg_match('#/(\d+(?:\.\d+)?)/[a-z]+\.[a-z]+$#', $path, $turn) && 0.0 !== (float) $turn[1] && str_starts_with($type, 'image/')) {
                        $image = imagecreatefromstring($body($response));
                        if ($image instanceof \GdImage) {
                            $back = imagerotate($image, (float) $turn[1], 0);
                            ob_start();
                            imagepng($back instanceof \GdImage ? $back : $image);
                            $replace((string) ob_get_clean(), 'image/png');
                        }
                    }
                    break;
                case 'mirror-ignored':
                    if ($served && 1 === preg_match('#/!\d+/[a-z]+\.[a-z]+$#', $path) && str_starts_with($type, 'image/')) {
                        $image = imagecreatefromstring($body($response));
                        if ($image instanceof \GdImage) {
                            imageflip($image, \IMG_FLIP_HORIZONTAL);
                            ob_start();
                            imagepng($image);
                            $replace((string) ob_get_clean(), 'image/png');
                        }
                    }
                    break;
                case 'gray-ignored':
                    if ($served && str_contains($path, '/gray.')) {
                        $replace(MediaFiles::rasterBytes('png', 200, 150), 'image/png');
                    }
                    break;
                case 'bitonal-is-gray':
                    if ($served && str_contains($path, '/bitonal.')) {
                        $image = imagecreatefromstring($body($response));
                        if ($image instanceof \GdImage) {
                            imagefilter($image, \IMG_FILTER_GRAYSCALE);
                            ob_start();
                            imagepng($image);
                            $replace((string) ob_get_clean(), 'image/png');
                        }
                    }
                    break;
                case 'format-ignored':
                    if ($served && 1 === preg_match('#\.(jpg|jpeg|gif|webp)$#', $path)) {
                        $image = imagecreatefromstring($body($response));
                        if ($image instanceof \GdImage) {
                            ob_start();
                            imagepng($image);
                            $replace((string) ob_get_clean(), 'image/png');
                        }
                    }
                    break;
                case 'jpg-extension-refused':
                    if ($served && str_ends_with($path, '.jpg')) {
                        $response->setStatusCode(400);
                    }
                    break;
                case 'refused-formats-served':
                    if (400 === $status && 1 === preg_match('#\.(bmp|tif|avif|svg)$#', $path) && $id > 0) {
                        $event->setResponse(new Response(MediaFiles::rasterBytes('png', 200, 150), 200, ['Content-Type' => 'image/png']));
                    }
                    break;
                case 'writes-on-refusal':
                    if (400 === $status && $id > 0) {
                        @mkdir($root.'/'.$id.'/full/max/0', 0o777, true);
                        file_put_contents($root.'/'.$id.'/full/max/0/refused.png', 'x');
                    }
                    break;
                case 'stores-nothing':
                case 'variant-not-stored':
                    // Served and never kept: see storedVariants() and beforeTheRequest().
                    if ($served && $id > 0) {
                        foreach ($this->storedVariants($id) as $variant) {
                            unlink($root.'/'.$id.'/'.$variant);
                        }
                    }
                    break;
                case 'ceiling-ignored':
                    if ($served && $id > 0 && \count($this->storedVariants($id)) >= 100) {
                        @mkdir($root.'/'.$id.'/over', 0o777, true);
                        file_put_contents($root.'/'.$id.'/over/'.bin2hex(random_bytes(3)).'.png', 'x');
                    }
                    break;
                case 'ceiling-global':
                    // The count of one image spills on the next: a variant of another image is dropped once a hundred are kept.
                    if ($served && $id > 0 && 1 === \count($this->storedVariants($id)) && str_contains($path, '/50,10/')) {
                        foreach ($this->storedVariants($id) as $variant) {
                            unlink($root.'/'.$id.'/'.$variant);
                        }
                    }
                    break;
                case 'drawing-stores-variant':
                    if ($served && $id > 0 && str_ends_with($path, '.svg')) {
                        @mkdir($root.'/'.$id.'/full/max/0', 0o777, true);
                        file_put_contents($root.'/'.$id.'/full/max/0/default.svg', 'x');
                    }
                    break;
                case 'video-stores-variant':
                    if ($served && str_starts_with($path, '/video-library/')) {
                        $video = $this->idIn($path);
                        @mkdir($root.'/'.$video, 0o777, true);
                        file_put_contents($root.'/'.$video.'/clip.mp4', 'x');
                    }
                    break;
                case 'limit-1000':
                    // A ceiling of 2 000 pixels whatever the source: no enlargement past the source twice.
                    if (400 === $status && str_contains($path, '/^3001,40/')) {
                        $event->setResponse(new Response(MediaFiles::rasterBytes('png', 3001, 40), 200, ['Content-Type' => 'image/png']));
                    }
                    break;
            }
        };
    }

    private function saboteurOfTheLibrary(TheliaMediaLibrary $real): MediaLibrary
    {
        $mode = (string) getenv('SABOTAGE');
        $root = $this->variantRoot();
        $directory = TheliaLibrary::getImageDirectory();

        return new class($real, $mode, $root, $directory) implements MediaLibrary {
            public function __construct(private readonly MediaLibrary $real, private readonly string $mode, private readonly string $root, private readonly string $directory)
            {
            }

            public function store(File $file, ?string $title, string $locale): MediaRecord
            {
                return $this->real->store($file, $title, $locale);
            }

            public function replace(int $id, File $file, string $locale): MediaRecord
            {
                $before = $this->real->find($id);
                $old = null !== $before && null !== $before->fileName ? $this->directory.$before->fileName : null;
                $oldBytes = null !== $old && is_file($old) ? (string) file_get_contents($old) : null;
                $variants = $this->snapshot($id);

                $record = $this->real->replace($id, $file, $locale);

                if ('replace-keeps-variants' === $this->mode) {
                    $this->restore($id, $variants);
                }

                if ('replace-keeps-old-file' === $this->mode && null !== $old && null !== $oldBytes) {
                    file_put_contents($old, $oldBytes);
                }

                return $record;
            }

            public function describe(int $id, string $locale, MediaTexts $texts): void
            {
                $this->real->describe($id, $locale, $texts);
            }

            public function markDecorative(int $id, bool $decorative): void
            {
                $this->real->markDecorative($id, $decorative);
            }

            public function delete(int $id): bool
            {
                $before = $this->real->find($id);
                $file = null !== $before && null !== $before->fileName ? $this->directory.$before->fileName : null;
                $bytes = null !== $file && is_file($file) ? (string) file_get_contents($file) : null;
                $variants = $this->snapshot($id);

                $done = $this->real->delete($id);

                if ('delete-keeps-variants' === $this->mode) {
                    $this->restore($id, $variants);
                }

                if ('delete-keeps-file' === $this->mode && null !== $file && null !== $bytes) {
                    file_put_contents($file, $bytes);
                }

                return $done;
            }

            public function find(int $id): ?MediaRecord
            {
                return $this->real->find($id);
            }

            public function findMany(array $ids): array
            {
                return $this->real->findMany($ids);
            }

            public function findByFileName(string $fileName): ?MediaRecord
            {
                return $this->real->findByFileName($fileName);
            }

            public function pathOf(MediaRecord $record): ?string
            {
                return $this->real->pathOf($record);
            }

            public function matching(array $ids, MediaCriteria $criteria): array
            {
                return $this->real->matching($ids, $criteria);
            }

            public function ordered(array $ids, MediaOrder $order, string $locale, string $fallbackLocale, int $offset, int $limit): array
            {
                return $this->real->ordered($ids, $order, $locale, $fallbackLocale, $offset, $limit);
            }

            /** @return array<string, string> */
            private function snapshot(int $id): array
            {
                $folder = $this->root.'/'.$id;
                $found = [];

                if (is_dir($folder)) {
                    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                        if ($file->isFile()) {
                            $found[$file->getPathname()] = (string) file_get_contents($file->getPathname());
                        }
                    }
                }

                return $found;
            }

            /** @param array<string, string> $files */
            private function restore(int $id, array $files): void
            {
                foreach ($files as $path => $bytes) {
                    if (!is_dir(\dirname($path))) {
                        mkdir(\dirname($path), 0o777, true);
                    }

                    file_put_contents($path, $bytes);
                }
            }
        };
    }
}
