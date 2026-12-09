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

namespace TheliaCMS\Webhook;

use OpenStudio\CmsBundle\Page\PageAnnouncer;
use Thelia\Domain\Webhook\WebhookPublisher;
use TheliaCMS\Model\CmsPageQuery;

/**
 * Tells the subscribers of the webhooks that a page went online or offline in
 * a language. Called once the change is committed; the publisher of the core
 * never throws, so a receiver that fails never fails the publication.
 */
final readonly class PageWebhooks implements PageAnnouncer
{
    public function __construct(
        private WebhookPublisher $publisher,
    ) {
    }

    public function published(int $pageId, string $locale): void
    {
        $this->publish(WebhookEvents::PAGE_PUBLISHED, $pageId, $locale);
    }

    public function takenOffline(int $pageId, string $locale): void
    {
        $this->publish(WebhookEvents::PAGE_UNPUBLISHED, $pageId, $locale);
    }

    /**
     * The payload reads the page at the locale published: the title and the
     * address of that language. The payload is a Propel resource of the host
     * (Thelia only): the page is read as the model it maps, from the table as it
     * is once the change is committed, and left at the locale it had.
     */
    private function publish(string $event, int $pageId, string $locale): void
    {
        $page = CmsPageQuery::create()->findPk($pageId);

        if (null === $page) {
            return;
        }

        $previous = $page->getLocale();
        $page->setLocale($locale);

        try {
            $this->publisher->publish($event, $page);
        } finally {
            $page->setLocale($previous);
        }
    }
}
