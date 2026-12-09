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

namespace TheliaCMS\Tests\Integration\Dashboard;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Install\LegalPageTemplates;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Dashboard\ShowcaseStats;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Tests\Integration\Page\SavedDraft;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaCMS\TheliaCMS;

/**
 * The block of the dashboard of a showcase site, rendered: the figures it reads from the reports over the pages (pages
 * online, written in each language, to translate again, written last) and the warning about a sample text still online.
 */
final class ShowcaseDashboardScreenTest extends AdminScreenTestCase
{
    public function testTheBlockShowsTheFiguresTheReportsGive(): void
    {
        $page = $this->createPage('Tableau de bord récent');
        $sample = $this->createPage('Mentions du tableau');
        CmsPageContentQuery::create()->filterByPageId($sample->getId())->findOne()?->setPublishedHtml(LegalPageTemplates::html(LegalPageTemplates::PAGES['legal-notice'][$this->templateLocale()]))->save();
        $other = $this->otherLanguage()->getLocale();
        $this->staleTranslation('Tableau traduit');
        $previous = TheliaCMS::getConfigValue(CmsSettings::SITE_MODE);
        TheliaCMS::setConfigValue(CmsSettings::SITE_MODE, SiteMode::Showcase->value);

        try {
            $dashboard = $this->screen('/admin');
            $figures = $this->getService(ShowcaseStats::class)->collect($this->locale());
        } finally {
            TheliaCMS::setConfigValue(CmsSettings::SITE_MODE, $previous ?? SiteMode::Commerce->value);
        }

        $block = $dashboard->filter('[data-testid="cms-dashboard"]');

        self::assertSame(1, $block->count());
        self::assertSame((string) $figures['pages_published'], trim($block->filter('.fs-3')->eq(1)->text()), 'The figure of the pages online.');
        self::assertGreaterThanOrEqual(2, $figures['pages_published']);
        self::assertStringContainsString('Tableau de bord récent', $block->filter('ul')->last()->text(), 'The pages written last are named.');
        self::assertStringContainsString((new \DateTimeImmutable())->format('d/m/Y'), $block->filter('ul')->last()->text(), 'With the day they were written.');
        self::assertStringContainsString('Mentions du tableau', $block->filter('[data-testid="cms-sample-text-warning"]')->text(), 'The sample text still online is named.');
        self::assertSame(1, $block->filter('[data-testid="cms-dashboard-stale-'.$other.'"]')->count(), 'The translation to do again is told in its language.');
        self::assertContains((int) $page->getId(), array_column($figures['recent_pages'], 'id'));
    }

    private function templateLocale(): string
    {
        return \array_key_exists($this->locale(), LegalPageTemplates::PAGES['legal-notice']) ? $this->locale() : 'en_US';
    }

    private function otherLanguage(): Lang
    {
        $other = LangQuery::create()->filterByActive(true)->filterById(Lang::getDefaultLanguage()->getId(), Criteria::NOT_EQUAL)->orderById()->findOne();
        self::assertNotNull($other, 'The shop of the tests has a second active language.');

        return $other;
    }

    /**
     * A page written in the language of the site, translated into the other one, and changed since.
     */
    private function staleTranslation(string $title): int
    {
        $writer = $this->getService(CmsPageWriter::class);
        $freshness = $this->getService(TranslationFreshness::class);
        $targets = $this->getService(ContentTargets::class);
        $other = $this->otherLanguage()->getLocale();
        $page = $this->createPage($title, published: false);
        $source = $targets->forPage((int) $page->getId(), $this->locale());
        $read = $freshness->read($source);
        SavedDraft::of($writer, $page, $other, new PageDraft(title: $title.' traduit'));
        $writer->saveContent((int) $page->getId(), $other, Document::richText('<h2>Written for the test</h2>'));
        $freshness->record($targets->forPage((int) $page->getId(), $other), $this->locale(), $read ?? throw new \LogicException('The page holds a source.'));
        $writer->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Changed</h2>'));

        return (int) $page->getId();
    }
}
