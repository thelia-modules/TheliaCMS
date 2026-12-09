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

namespace TheliaCMS\Tests\Integration\Address;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Tests\Contract\Address\PageAddressesContract;
use OpenStudio\CmsBundle\Tests\Contract\Address\PageUrlsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RequestContext;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\RewritingUrl;
use Thelia\Model\RewritingUrlQuery;
use Thelia\Test\IntegrationTestCase;
use Thelia\Tools\URL;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Address\TheliaPageUrls;
use TheliaCMS\Http\CoreUrls;
use TheliaCMS\TheliaCMS;

/**
 * The addresses of the pages on Thelia: rows of `rewriting_url` under the
 * view of the module, written through the rewriting trait of the core, and
 * their absolute form through its URL service.
 */
final class TheliaPageAddressesTest extends IntegrationTestCase
{
    use PageAddressesContract;
    use PageUrlsContract;

    /** Far above the pages of the test database: the store reads no row of `cms_page`. */
    private int $lastPage = 900000;

    /** @var list<HttpRequest> */
    private array $setAside = [];

    /** The URL service of the core before the test served the site elsewhere. */
    private ?URL $formerUrls = null;

    protected function tearDown(): void
    {
        $requests = $this->requests();

        while (null !== $requests->pop()) {
            // The requests of the test go.
        }

        foreach ($this->setAside as $request) {
            $requests->push($request);
        }

        if ($this->formerUrls instanceof URL) {
            (new \ReflectionProperty(URL::class, 'instance'))->setValue(null, $this->formerUrls);
        }

        URL::clearInstanceRewritingUrlCache();

        parent::tearDown();
    }

    public function testARedirectionOfAnotherObjectToAPageGoesWithThePage(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'atelier');
        $this->heldByAnotherObject('ancien-contenu');
        RewritingUrlQuery::create()->findOneByUrl('ancien-contenu')?->setRedirected(RewritingUrlQuery::create()->findOneByUrl('atelier')?->getId())->save();

        $removed = $addresses->removeOfPages([$page]);

        self::assertSame([2, 1], [$removed->total, $removed->ofOtherViews]);
        self::assertNull(RewritingUrlQuery::create()->findOneByUrl('ancien-contenu'));
    }

    public function testThePathOfAPageWithNoAddressIsWhatTheUrlServiceOfTheCoreFallsBackOn(): void
    {
        $page = $this->aPage();
        $urls = $this->servedAt('https://atelier-lune.example', [], $this->addresses());

        self::assertStringContainsString('cmspage_id='.$page, $urls->path($page, 'fr_FR'));
    }

    protected function addresses(): PageAddresses
    {
        $addresses = new TheliaPageAddresses();

        // The rows a test database may hold on the addresses the contract writes.
        RewritingUrlQuery::create()->filterByView(TheliaCMS::PAGE_VIEW)->update(['Redirected' => null]);
        $addresses->removeOfAllPages();

        return $addresses;
    }

    protected function aPage(): int
    {
        return ++$this->lastPage;
    }

    protected function heldByAnotherObject(string $address): void
    {
        (new RewritingUrl())
            ->setUrl($address)
            ->setView('product')
            ->setViewId('1')
            ->setViewLocale('fr_FR')
            ->save();
    }

    protected function servedAt(string $siteUrl, array $languages, PageAddresses $addresses): PageUrls
    {
        $requests = $this->requests();

        while (null !== $request = $requests->pop()) {
            $this->setAside[] = $request;
        }

        // The URL service of the core reads the address the shop is browsed on from the main request;
        // a new one, as the kernel builds it, since the one a former test left may have no request stack.
        $requests->push(Request::create($siteUrl.'/'));
        $this->formerUrls ??= CoreUrls::instance();
        (new URL(null, null, $requests))->setRequestContext(RequestContext::fromUri($siteUrl));

        return new TheliaPageUrls(new InMemoryLanguages($languages));
    }

    private function requests(): RequestStack
    {
        /** @var RequestStack $requests */
        $requests = $this->getService(RequestStack::class);

        return $requests;
    }
}
