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

namespace TheliaCMS\Address;

use OpenStudio\CmsBundle\Address\AddressForm;
use OpenStudio\CmsBundle\Address\AddressHolder;
use OpenStudio\CmsBundle\Address\AddressTakenException;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\RemovedAddresses;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\ConfigQuery;
use Thelia\Model\RewritingUrl;
use Thelia\Model\RewritingUrlQuery;
use Thelia\Model\Tools\UrlRewritingTrait;
use Thelia\Tools\URL;
use TheliaCMS\Page\PageAddressRemover;
use TheliaCMS\TheliaCMS;

/**
 * The addresses of the pages in the rewriting table of Thelia, `rewriting_url`,
 * under the view of the module: the rewriting router of the core serves them
 * before any route, and answers 301 on a row whose `redirected` is set.
 *
 * A write goes through the rewriting trait of the core, as a product or a
 * folder of the shop does: it takes over a former or obsolete address, keeps
 * the address left behind as a 301, and clears what the URL service of the
 * core remembered. The bytes stored are the ones given, never the ones the
 * sanitizer of the core would have made of them.
 */
final readonly class TheliaPageAddresses implements PageAddresses
{
    public function __construct(
        private PageAddressRemover $remover = new PageAddressRemover(),
    ) {
    }

    public function write(int $pageId, string $locale, string $address): void
    {
        AddressForm::check($address);

        $holder = $this->holder($address);

        if (!$holder->lets($pageId, $locale)) {
            throw new AddressTakenException($address, $holder);
        }

        $this->page($pageId)->setRewrittenUrl($locale, $address);

        // A new row goes through the sanitizer of the core (RewritingUrl::preInsert()): it
        // transliterates accents, drops the characters it does not expect, and prefixes the id
        // of the page when the result collides. The address was found free as it is given, so
        // the row is put back on it: the page answers where the core says it does.
        $written = RewritingUrlQuery::create()
            ->filterByView(TheliaCMS::PAGE_VIEW)
            ->filterByViewId((string) $pageId)
            ->filterByViewLocale($locale)
            ->filterByRedirected(null, Criteria::ISNULL)
            ->findOne();

        if ($written instanceof RewritingUrl && $written->getUrl() !== $address) {
            RewritingUrlQuery::create()->filterById($written->getId())->update(['Url' => $address]);
            URL::clearInstanceRewritingUrlCache();
        }
    }

    public function current(int $pageId, string $locale): ?string
    {
        return $this->currentOf([$pageId], $locale)[$pageId] ?? null;
    }

    public function currentOf(array $pageIds, string $locale): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $rows = RewritingUrlQuery::create()
            ->filterByView(TheliaCMS::PAGE_VIEW)
            ->filterByViewId(array_map(strval(...), $pageIds), Criteria::IN)
            ->filterByViewLocale($locale)
            // A redirection is an address the page used to answer on.
            ->filterByRedirected(null, Criteria::ISNULL)
            ->orderById()
            ->select(['ViewId', 'Url'])
            ->find()
            ->toArray();

        $addresses = [];

        foreach ($rows as $row) {
            $addresses[(int) $row['ViewId']] = (string) $row['Url'];
        }

        return $addresses;
    }

    public function locales(int $pageId): array
    {
        $locales = RewritingUrlQuery::create()
            ->filterByView(TheliaCMS::PAGE_VIEW)
            ->filterByViewId((string) $pageId)
            ->filterByRedirected(null, Criteria::ISNULL)
            ->select(['ViewLocale'])
            ->find()
            ->toArray();

        return array_values(array_unique(array_map(strval(...), $locales)));
    }

    /**
     * `rewriting_url.url` is a VARBINARY with a unique index: one indexed
     * lookup on an exact byte string.
     */
    public function holder(string $address): AddressHolder
    {
        $row = RewritingUrlQuery::create()->filterByUrl($address)->orderById(Criteria::DESC)->findOne();

        if (!$row instanceof RewritingUrl) {
            return AddressHolder::nobody();
        }

        $view = (string) $row->getView();
        $isPage = TheliaCMS::PAGE_VIEW === $view;

        // A redirection, the obsolete address of an object deleted, or a bare
        // alias row with no view: nobody answers on it as its own address.
        if (null !== $row->getRedirected() || '' === $view || ConfigQuery::getObsoleteRewrittenUrlView() === $view) {
            return $isPage ? AddressHolder::former((int) $row->getViewId(), (string) $row->getViewLocale()) : AddressHolder::former();
        }

        if ($isPage) {
            return AddressHolder::page((int) $row->getViewId(), (string) $row->getViewLocale());
        }

        return AddressHolder::otherObject(\sprintf('%s #%s', $view, (string) $row->getViewId()));
    }

    public function removeOfPages(array $pageIds): RemovedAddresses
    {
        return $this->remover->removeOfPages($pageIds);
    }

    public function removeOfAllPages(): RemovedAddresses
    {
        return $this->remover->removeOfAllPages();
    }

    /**
     * What the rewriting trait of the core needs of a page: its id and its
     * view, and no row of `cms_page` read for it.
     */
    private function page(int $pageId): object
    {
        return new class($pageId) {
            use UrlRewritingTrait;

            public function __construct(
                private readonly int $id,
            ) {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getRewrittenUrlViewName(): string
            {
                return TheliaCMS::PAGE_VIEW;
            }
        };
    }
}
