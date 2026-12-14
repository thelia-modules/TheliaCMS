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

namespace TheliaCMS\Tests\Integration\Webhook;

use Propel\Runtime\Propel;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Thelia\Api\Bridge\Propel\Service\ApiResourcePropelTransformerService;
use Thelia\Api\Security\PurchasePriceVoter;
use Thelia\Domain\Webhook\WebhookEventCatalog;
use Thelia\Domain\Webhook\WebhookPayloadBuilder;
use Thelia\Domain\Webhook\WebhookStatus;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;
use TheliaCMS\Webhook\PagePayload;

/**
 * The page payload goes through the builder of the core as a resource of its
 * own would, though no route serves it.
 */
final class PagePayloadTest extends CmsIntegrationTestCase
{
    private const string EVENT = 'cms_page.published';

    public function testTheFullPayloadDescribesThePageInTheLanguagePublished(): void
    {
        $page = $this->createPage('Nos engagements');
        $page->setLocale($this->locale());

        $data = $this->builder()->data(self::EVENT, $page, WebhookStatus::PAYLOAD_FULL);

        $content = CmsPageContentQuery::create()->filterByPageId($page->getId())->filterByLocale($this->locale())->findOne();
        self::assertNotNull($content);
        self::assertSame(
            ['id', 'locale', 'title', 'type', 'url', 'publishedAt'],
            array_keys($data),
        );
        self::assertSame($page->getId(), $data['id']);
        self::assertSame($this->locale(), $data['locale']);
        self::assertSame('Nos engagements', $data['title']);
        self::assertSame('default', $data['type']);
        self::assertMatchesRegularExpression('#^https?://[^/]+/nos-engagements$#', $data['url']);
        self::assertSame($content->getPublishedAt()?->format(\DateTimeInterface::RFC3339), $data['publishedAt']);
    }

    public function testThePublicationDateIsNotTheDateOfTheLastWrite(): void
    {
        $page = $this->createPage('Nos valeurs');
        $page->setLocale($this->locale());
        Propel::getConnection('TheliaMain')->exec(\sprintf("UPDATE cms_page_content SET updated_at = '2031-01-02 03:04:05' WHERE page_id = %d", $page->getId()));
        CmsPageContentTableMap::clearInstancePool();

        $data = $this->builder()->data(self::EVENT, $page, WebhookStatus::PAYLOAD_FULL);
        $published = Propel::getConnection('TheliaMain')->query(\sprintf('SELECT published_at FROM cms_page_content WHERE page_id = %d', $page->getId()))->fetchColumn();

        self::assertSame((new \DateTimeImmutable((string) $published))->format(\DateTimeInterface::RFC3339), $data['publishedAt']);
        self::assertNotSame('2031-01-02T03:04:05', substr((string) $data['publishedAt'], 0, 19));
    }

    public function testTheHomePageIsGivenAtTheRootOfTheSite(): void
    {
        $page = $this->createPage('Accueil');
        $page->setLocale($this->locale());
        $previous = TheliaCMS::getConfigValue('home_page_id');
        TheliaCMS::setConfigValue('home_page_id', (string) $page->getId());

        try {
            $data = $this->builder()->data(self::EVENT, $page, WebhookStatus::PAYLOAD_FULL);
        } finally {
            TheliaCMS::setConfigValue('home_page_id', $previous);
        }

        self::assertMatchesRegularExpression('#^https?://[^/]+/$#', $data['url']);
    }

    public function testTheIdentifiersPayloadIsThePageId(): void
    {
        $page = $this->createPage('Nos engagements');
        $page->setLocale($this->locale());

        self::assertSame(['id' => $page->getId()], $this->builder()->data(self::EVENT, $page, WebhookStatus::PAYLOAD_IDENTIFIERS));
    }

    private function builder(): WebhookPayloadBuilder
    {
        /** @var ApiResourcePropelTransformerService $transformer */
        $transformer = $this->getService(ApiResourcePropelTransformerService::class);
        /** @var NormalizerInterface $normalizer */
        $normalizer = static::getContainer()->get('serializer');

        $arguments = [
            new WebhookEventCatalog([self::EVENT => ['resource' => PagePayload::class, 'groups' => [PagePayload::GROUP]]]),
            $transformer,
            $normalizer,
        ];

        // Thelia 3.5 adds the purchase price voter as a fourth argument; 3.4 has three.
        $reflection = new \ReflectionClass(WebhookPayloadBuilder::class);
        if ($reflection->getConstructor()?->getNumberOfParameters() > 3) {
            $arguments[] = static::getContainer()->get(PurchasePriceVoter::class);
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
