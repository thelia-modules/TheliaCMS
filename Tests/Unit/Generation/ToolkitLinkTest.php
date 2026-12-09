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

namespace TheliaCMS\Tests\Unit\Generation;

use FlexyBundle\Toolkit\StoryProviderInterface;
use OpenStudio\UxShowcaseBundle\Access\ShowcaseAccessInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use TheliaCMS\Generation\Admin\ToolkitLink;

/**
 * The link to the page of every section: there with the Flexy theme where the
 * kernel runs in debug or the theme opens its toolkit (THEME_TOOLKIT),
 * nowhere otherwise, since the toolkit answers nowhere else.
 */
final class ToolkitLinkTest extends TestCase
{
    public function testLinksToThePageOfEverySectionInDebug(): void
    {
        if (!interface_exists(StoryProviderInterface::class)) {
            self::markTestSkipped('The theme has no toolkit: the section stories cannot load.');
        }

        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/'.$route.'/'.$parameters['slug']);

        self::assertSame('/toolkit_show/cms-all-sections', (new ToolkitLink($urls, true, showcasePages: false))->url());
    }

    public function testLinksNowhereOutsideDebug(): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/toolkit/cms-all-sections');

        self::assertNull((new ToolkitLink($urls, false, storiesAvailable: true, showcasePages: false, themeToolkit: false))->url(), 'The toolkit answers 404 outside debug unless the theme opens it.');
    }

    public function testLinksToThePageOfEverySectionWhereTheThemeOpensItsToolkit(): void
    {
        if (!interface_exists(StoryProviderInterface::class)) {
            self::markTestSkipped('The theme has no toolkit: the section stories cannot load.');
        }

        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/toolkit/cms-all-sections');

        self::assertSame(
            '/toolkit/cms-all-sections',
            (new ToolkitLink($urls, false, storiesAvailable: true, showcasePages: false, themeToolkit: true))->url(),
            'THEME_TOOLKIT opens the toolkit outside debug.',
        );
    }

    public function testLinksAComponentToItsSectionOfThePage(): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/toolkit/cms-all-sections');
        $toolkit = new ToolkitLink($urls, true, storiesAvailable: true, showcasePages: false);

        self::assertSame('/toolkit/cms-all-sections#partial-cms-form', $toolkit->component('Partial:cms-form'), 'The id the toolkit page gives the section: lower case, a colon made a dash.');
        self::assertSame('/toolkit/cms-all-sections#layouts-crossselling-base', $toolkit->component('Layouts:CrossSelling:Base'));
        self::assertNull((new ToolkitLink($urls, false, storiesAvailable: true, showcasePages: false, themeToolkit: false))->component('Partial:cms-form'), 'No section where the toolkit does not answer.');
    }

    public function testLinksNowhereWithoutTheToolkit(): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willThrowException(new RouteNotFoundException());

        self::assertNull((new ToolkitLink($urls, true, showcasePages: false))->url(), 'Another theme has no toolkit.');
    }

    public function testLinksNowhereWhenTheThemeHasNoStories(): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/toolkit/cms-all-sections');

        self::assertNull(
            (new ToolkitLink($urls, true, storiesAvailable: false, showcasePages: false))->url(),
            'A theme with a toolkit of its own but without the stories of Flexy lists no page of sections.',
        );
    }

    public function testWithoutAToolkitTheLinkIsThePageOfTheShowcaseWhateverTheDebugAndTheToolkitVariable(): void
    {
        $toolkit = new ToolkitLink(self::showcaseUrls(), false, themeToolkit: false, requests: self::requestInHand(), access: self::access(true), showcasePages: true);

        self::assertSame('/_showcase/flexy/_docs/cms-all-sections', $toolkit->url(), 'The page of the showcase, with its menu; THEME_TOOLKIT and the debug flag do not decide.');
    }

    public function testWithoutAToolkitAComponentOpensTheBarePreviewOfThePageAtItsSection(): void
    {
        $toolkit = new ToolkitLink(self::showcaseUrls(), false, requests: self::requestInHand(), access: self::access(true), showcasePages: true);

        self::assertSame('/_showcase/flexy/_docs/cms-all-sections/preview#partial-cms-form', $toolkit->component('Partial:cms-form'), 'The bare page, not the framed one: an anchor on the framed page would not scroll.');
        self::assertSame('/_showcase/flexy/_docs/cms-all-sections/preview#layouts-crossselling-base', $toolkit->component('Layouts:CrossSelling:Base'));
    }

    public function testWithoutAToolkitARequestTheShowcaseRefusesGetsNoLink(): void
    {
        $toolkit = new ToolkitLink(self::showcaseUrls(), true, themeToolkit: true, requests: self::requestInHand(), access: self::access(false), showcasePages: true);

        self::assertNull($toolkit->url(), 'The showcase answers 404 to whoever it refuses: debug and THEME_TOOLKIT open nothing.');
        self::assertNull($toolkit->component('Partial:cms-form'));
    }

    public function testWithoutAToolkitAShowcaseThatIsNotRegisteredOrHasNoRequestToJudgeGetsNoLink(): void
    {
        $noAccessService = new ToolkitLink(self::showcaseUrls(), true, requests: self::requestInHand(), showcasePages: true);
        $noRequest = new ToolkitLink(self::showcaseUrls(), true, requests: new RequestStack(), access: self::access(true), showcasePages: true);

        self::assertNull($noAccessService->url());
        self::assertNull($noAccessService->component('Partial:cms-form'));
        self::assertNull($noRequest->url());
        self::assertNull($noRequest->component('Partial:cms-form'));
    }

    public function testWithoutAToolkitAHostThatHasNotImportedTheRoutesOfTheShowcaseGetsNoLinkAndNoError(): void
    {
        $toolkit = new ToolkitLink(new UrlGenerator(new RouteCollection(), new RequestContext()), true, requests: self::requestInHand(), access: self::access(true), showcasePages: true);

        self::assertNull($toolkit->url());
        self::assertNull($toolkit->component('Partial:cms-form'));
    }

    public function testWhereTheShowcaseTakesNoPageTheThemeWithoutToolkitHasNoLink(): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willThrowException(new RouteNotFoundException());

        $toolkit = new ToolkitLink($urls, true, requests: self::requestInHand(), access: self::access(true), showcasePages: false);

        self::assertNull($toolkit->url(), 'No page given to the showcase: neither toolkit route nor link to it.');
        self::assertNull($toolkit->component('Partial:cms-form'));
    }

    private static function showcaseUrls(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('ux_showcase_doc', new Route('/_showcase/{library}/_docs/{slug}'));
        $routes->add('ux_showcase_doc_preview', new Route('/_showcase/{library}/_docs/{slug}/preview'));

        return new UrlGenerator($routes, new RequestContext());
    }

    private static function requestInHand(): RequestStack
    {
        $requests = new RequestStack();
        $requests->push(Request::create('/admin/cms/components'));

        return $requests;
    }

    private static function access(bool $granted): ShowcaseAccessInterface
    {
        if (!interface_exists(ShowcaseAccessInterface::class)) {
            self::markTestSkipped('The component showcase is not installed.');
        }

        return new readonly class($granted) implements ShowcaseAccessInterface {
            public function __construct(private bool $granted)
            {
            }

            public function isGranted(Request $request): bool
            {
                return $this->granted;
            }
        };
    }
}
