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

namespace TheliaCMS\Tests\Integration\Page\Head;

use OpenStudio\CmsBundle\Front\ThemeTemplateRenderer;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Template\TemplateHelperInterface;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * What the two page templates of the module hand to the layout of the theme, read in the head it prints:
 * the template the theme takes for a page (the Flexy one of the module), and the fallback template that any other Twig theme takes.
 */
final class PageHeadRenderingTest extends CmsIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->useAnInstalledFrontTheme();

        if ('flexy' !== $this->getService(TemplateHelperInterface::class)->getActiveFrontTemplate()->getName()) {
            self::markTestSkipped('The layout the two templates are drawn in is the one of Flexy.');
        }
    }

    public function testTheFlexyTemplateGivesTheTitleDescriptionRobotsAndCardOfTheHead(): void
    {
        $page = $this->createPage('Nos tarifs');
        $this->localized($page)->setMetaTitle('Tarifs pour Google')->setMetaDescription('Nos prix')->setNoindex(1)->setNofollow(1)->setTwitterCard('summary')->save();

        $head = $this->headOf($page, null);

        self::assertSame('Tarifs pour Google', $head->filter('title')->text());
        self::assertSame('Nos prix', $head->filter('meta[name="description"]')->attr('content'));
        self::assertSame('noindex, nofollow', $head->filter('meta[name="robots"]')->attr('content'));
        self::assertSame('summary', $head->filter('meta[name="twitter:card"]')->attr('content'));
        self::assertSame('article', $head->filter('meta[property="og:type"]')->attr('content'));
    }

    public function testTheFlexyTemplateGivesTheImageOfTheHeadElseTheLogoOfTheTheme(): void
    {
        $library = $this->getService(CmsMediaLibrary::class);
        $page = $this->createPage('Notre atelier');
        $withoutImage = $this->headOf($page, null);
        self::assertCount(0, $withoutImage->filter('meta[name="robots"]'), 'A page that asks for nothing prints no robots tag.');

        $image = new LibraryImage();
        $image->setLocale($this->locale())->setFileName('atelier.jpg')->setTitle('atelier.jpg');
        $image->save();
        $library->tag((int) $image->getId());
        $page->setImageId((int) $image->getId());
        $page->save();
        $withImage = $this->headOf($page, null);

        self::assertStringContainsString('http://localhost/image-library/'.$image->getId().'/', $withImage->filter('meta[property="og:image"]')->attr('content'));
        self::assertSame($withImage->filter('meta[property="og:image"]')->attr('content'), $withImage->filter('meta[name="twitter:image"]')->attr('content'));
        self::assertStringNotContainsString('/image-library/'.$image->getId().'/', (string) ($withoutImage->filter('meta[property="og:image"]')->count() ? $withoutImage->filter('meta[property="og:image"]')->attr('content') : ''));
    }

    public function testTheFlexyTemplateLeavesTheSocialTitleAndDescriptionToTheLayoutWhenNoneIsTyped(): void
    {
        $plain = $this->createPage('Nos engagements');
        $social = $this->createPage('Notre équipe');
        $this->localized($plain)->setMetaDescription('Ce que nous promettons')->save();
        $this->localized($social)->setOgTitle('Rencontrez-nous')->setOgDescription('Douze personnes')->save();

        $plainHead = $this->headOf($plain, null);
        $socialHead = $this->headOf($social, null);

        self::assertSame('Nos engagements', $plainHead->filter('meta[property="og:title"]')->attr('content'));
        self::assertSame('Ce que nous promettons', $plainHead->filter('meta[property="og:description"]')->attr('content'));
        self::assertSame('Rencontrez-nous', $socialHead->filter('meta[property="og:title"]')->attr('content'));
        self::assertSame('Douze personnes', $socialHead->filter('meta[property="og:description"]')->attr('content'));
    }

    public function testTheFallbackTemplateGivesTheTitleDescriptionAndRobotsOfTheHead(): void
    {
        $page = $this->createPage('Nos tarifs');
        $this->localized($page)->setMetaTitle('Tarifs pour Google')->setMetaDescription('Nos prix')->setNofollow(1)->save();

        $head = $this->headOf($page, '@OpenStudioCms/front/cmspage.html.twig');

        self::assertSame('Tarifs pour Google', $head->filter('title')->text());
        self::assertSame('Nos prix', $head->filter('meta[name="description"]')->attr('content'));
        self::assertSame('index, nofollow', $head->filter('meta[name="robots"]')->attr('content'));
    }

    private function localized(CmsPage $page): CmsPage
    {
        return $page->setLocale($this->locale());
    }

    private function headOf(CmsPage $page, ?string $template): Crawler
    {
        $published = $this->getService(PublishedPageRepository::class)->find((int) $page->getId(), $this->locale());
        self::assertNotNull($published);
        $head = $this->getService(PageHeads::class)->of($published);
        // No template given: the one the theme takes for a page (the template of the module for Flexy).
        $html = null === $template
            ? $this->getService(CmsPageRenderer::class)->render($published, $head)
            : $this->getService(ThemeTemplateRenderer::class)->renderTemplate($template, ['cms_page' => $published, 'cms_head' => $head]);

        return (new Crawler($html))->filter('head');
    }
}
