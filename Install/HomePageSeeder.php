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

namespace TheliaCMS\Install;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\DocumentRenderer;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\HighlightsSection;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Storage\Transactions;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\LangQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Storage\PropelTransactionBoundary;

/**
 * Creates an example home page on the first activation, published and set as
 * the home page of the site, so that a new site opens on a page of the CMS the
 * editor only has to rewrite.
 *
 * It opens on its own sections, without the title band (`title_band = 0`): a
 * free text, then highlights with no picture, the media library being empty
 * at that point. It is written in the languages the seeder has a text for;
 * in another one `/` keeps the index of the theme, as for any home page not
 * published in a language.
 *
 * The services of the module do not exist yet in the container that activates
 * it: the document is rendered here with the two components it holds, and the
 * draft and the published version carry that HTML. The next save of the page
 * renders it again through the writer, as for any page.
 */
final readonly class HomePageSeeder
{
    /** What the home page says, by locale. */
    public const array PAGES = [
        'fr_FR' => [
            'title' => 'Accueil',
            'heading' => 'Bienvenue dans notre boutique',
            'intro' => 'Présentez ici votre boutique : ce que vous vendez, pour qui, et ce qui vous distingue. Cette page est la page d’accueil du site ; modifiez-la depuis CMS > Pages.',
            'blocks' => [
                ['title' => 'Nouveautés', 'text' => 'Les derniers produits arrivés en boutique.', 'button' => 'Découvrir'],
                ['title' => 'Meilleures ventes', 'text' => 'Les produits que nos clients préfèrent.', 'button' => 'Voir la sélection'],
                ['title' => 'Offres du moment', 'text' => 'Des prix doux, pour un temps limité.', 'button' => 'En profiter'],
            ],
        ],
        'en_US' => [
            'title' => 'Home',
            'heading' => 'Welcome to our shop',
            'intro' => 'Present your shop here: what you sell, to whom, and what sets you apart. This page is the home page of the site; change it from CMS > Pages.',
            'blocks' => [
                ['title' => 'New arrivals', 'text' => 'The latest products in the shop.', 'button' => 'Discover'],
                ['title' => 'Best sellers', 'text' => 'The products our customers like best.', 'button' => 'See the selection'],
                ['title' => 'Current offers', 'text' => 'Gentle prices, for a limited time.', 'button' => 'Take advantage'],
            ],
        ],
    ];

    public function __construct(
        private CmsUrlService $urls = new CmsUrlService(new TheliaPageAddresses(), new PropelPageRows()),
        private DocumentRenderer $renderer = new DocumentRenderer(new SectionCatalog([new RichTextSection(), new HighlightsSection()])),
        private CmsSettings $settings = new CmsSettings(new ModuleConfigSettingStore()),
        private PageRows $pages = new PropelPageRows(),
        private Transactions $transactions = new Transactions(new PropelTransactionBoundary()),
        private PageContentRows $contents = new PropelPageContentRows(),
    ) {
    }

    /**
     * @return int|null the id of the home page, or null when no active language has a text
     */
    public function seed(): ?int
    {
        // Default language first: it takes the clean address.
        $locales = [];

        foreach (LangQuery::create()->filterByActive(true)->orderByByDefault(Criteria::DESC)->orderByPosition()->find() as $lang) {
            if (isset(self::PAGES[(string) $lang->getLocale()])) {
                $locales[] = (string) $lang->getLocale();
            }
        }

        if ([] === $locales) {
            return null;
        }

        $pageId = $this->transactions->run(function () use ($locales): int {
            $pageId = $this->pages->create(new NewPage(titleBand: 0));

            foreach ($locales as $locale) {
                $this->pages->writeTexts($pageId, new StoredPageTexts($locale, self::PAGES[$locale]['title']), null);
            }

            return $pageId;
        });

        foreach ($locales as $locale) {
            $document = self::document(self::PAGES[$locale]);
            $html = $this->renderer->render($document, $locale);

            // The draft and its publication in one unit: the publication stamps its date and the one of the last change from one reading of the clock, so the page is not "changed since".
            $this->transactions->run(function () use ($pageId, $locale, $document, $html): void {
                $this->contents->create(new NewPageContent($pageId, $locale, $document->toJson(), $html));
                $this->contents->publish($pageId, $locale, new ContentSnapshot($document->toJson(), $html, null));
            });

            $this->urls->refreshPage($pageId, $locale);
        }

        $this->settings->saveHomePageId($pageId);

        return $pageId;
    }

    /**
     * @param array{title: string, heading: string, intro: string, blocks: list<array{title: string, text: string, button: string}>} $text
     */
    public static function document(array $text): Document
    {
        // No level 1 heading: the template keeps the title of the page as one.
        $intro = '<h2>'.htmlspecialchars($text['heading'], \ENT_QUOTES).'</h2><p>'.htmlspecialchars($text['intro'], \ENT_QUOTES).'</p>';

        return Document::fromArray([
            'version' => 1,
            'sections' => [
                ['id' => 'intro', 'component' => RichTextSection::NAME, 'props' => ['html' => $intro]],
                ['id' => 'highlights', 'component' => HighlightsSection::NAME, 'props' => ['blocks' => array_map(
                    static fn (array $block): array => [
                        'title' => $block['title'],
                        'text' => $block['text'],
                        'button_label' => $block['button'],
                        'button_url' => '/',
                        'image' => null,
                        'image_alt' => '',
                        'image_mobile' => null,
                        'focus_x' => 50,
                        'focus_y' => 50,
                    ],
                    $text['blocks'],
                )]],
            ],
        ]);
    }
}
