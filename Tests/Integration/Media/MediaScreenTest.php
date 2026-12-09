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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\MediaScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Media\Video\PropelVideoConversionRows;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\TheliaLibrary;

/**
 * The media screens on Thelia, in the layout of its back office: the contract of the screens. What is this host's own
 * (catalogue items that use an image, the legacy `edit_language_id` link) stays in `MediaScreenHostTest`.
 */
final class MediaScreenTest extends AdminScreenTestCase
{
    use MediaScreenContract;

    protected function tearDown(): void
    {
        foreach ($this->getService(CmsMediaLibrary::class)->images() as $image) {
            $file = TheliaLibrary::getImageDirectory().$image->fileName;

            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function sendFiles(string $url, array $parameters, array $files, array $server = []): int
    {
        $this->client->request('POST', $url, $parameters, $files, [] === $server ? self::SAME_SITE : $server);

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
        return (string) $this->client->getInternalResponse()->getContent();
    }

    protected function lastStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function lastContentType(): string
    {
        return (string) $this->client->getResponse()->headers->get('Content-Type');
    }

    protected function signInAsViewerOfTheMedia(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::MEDIA => [AccessManager::VIEW],
        ]));
    }

    protected function setConversion(int $videoId, string $status): void
    {
        $rows = $this->getService(PropelVideoConversionRows::class);
        $conversion = $rows->queue($videoId);

        if ('ready' === $status) {
            $rows->finish($conversion, null);
        }
    }

    protected function givenAPageUsing(int $imageId, string $title): int
    {
        $page = $this->createPage($title, published: false);
        $this->getService(CmsPageWriter::class)->saveContent((int) $page->getId(), $this->locale(), Document::richText(\sprintf('<img src="/image-library/%d/full/800,600/0/default.jpg" alt="">', $imageId)));

        return (int) $page->getId();
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}
