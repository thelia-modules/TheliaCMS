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

namespace TheliaCMS\Tests\Integration\ImportExport;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * What the import writes of a page, column by column, read back through the storage: the page, its texts in a
 * language, its content, its search row and its address (lot J2b2). The file is written by hand, so each value is
 * one nothing else in the site could have put there.
 */
final class PageImportColumnsTest extends CmsIntegrationTestCase
{
    use ClockSensitiveTrait;

    public function testEveryColumnOfAPageItsTextsAndItsContentComesInAsTheFileGivesIt(): void
    {
        self::mockTime('2026-06-10 08:00:00');
        $locale = $this->locale();
        $image = (new LibraryImage())->setLocale($locale)->setFileName('page-import-columns.jpg')->setTitle('Image des colonnes');
        $image->save();
        $document = Document::richText('<p>Brouillon</p>')->toJson();
        $published = Document::richText('<p>En ligne des colonnes</p>')->toJson();

        $report = $this->import([[
            'uid' => 'p-columns',
            'parent' => null,
            'position' => 4,
            'visible' => true,
            'page_type' => 'default',
            'title_band' => false,
            'fields' => ['champ' => 'valeur'],
            'tag' => 'Étiquette des colonnes',
            'image_id' => 5,
            'publish_at' => '2026-03-04T10:20:30+00:00',
            'unpublish_at' => '2026-09-05T11:21:31+00:00',
            'translations' => [$locale => [
                'title' => 'Page des colonnes',
                'slug' => 'page-des-colonnes',
                'fixed_url' => ' Adresse-Fixe/Des-Colonnes ',
                'chapo' => '<p>Résumé des colonnes</p>',
                'description' => '<p>Description des colonnes</p>',
                'meta_title' => 'Titre méta',
                'meta_description' => 'Description méta',
                'og_title' => 'Titre social',
                'og_description' => 'Description sociale',
                'og_image_id' => 5,
                'twitter_card' => 'summary',
                'canonical' => 'https://example.test/colonnes',
                'noindex' => true,
                'nofollow' => true,
                'fields' => ['langue' => 'texte'],
            ]],
            'contents' => [$locale => [
                'draft_document' => $document,
                'draft_html' => '<p>Brouillon</p>',
                'published_document' => $published,
                'published_html' => '<p>En ligne des colonnes</p>',
                'published_at' => '2026-03-04T10:20:30+00:00',
                'updated_at' => '2026-04-05T12:00:00+00:00',
            ]],
        ], [
            'uid' => 'p-hidden',
            'parent' => null,
            'position' => 1,
            'visible' => false,
            'translations' => [$locale => ['title' => 'Page cachée par le fichier', 'slug' => 'page-cachee-par-le-fichier']],
        ], [
            'uid' => 'p-dated-by-publication',
            'parent' => null,
            'translations' => [$locale => ['title' => 'Datée par sa publication', 'slug' => 'datee-par-sa-publication']],
            'contents' => [$locale => [
                'draft_document' => $document,
                'draft_html' => '<p>Brouillon</p>',
                'published_document' => $published,
                'published_html' => '<p>Mot du texte publié</p>',
                'published_at' => '2026-05-06T07:08:09+00:00',
            ]],
        ], [
            'uid' => 'p-draft',
            'parent' => null,
            'translations' => [$locale => ['title' => 'Brouillon seul', 'slug' => 'brouillon-seul']],
            'contents' => [$locale => ['draft_document' => $document, 'draft_html' => '<p>Brouillon</p>']],
        ], [
            'uid' => 'p-empty-slug',
            'parent' => null,
            'translations' => [$locale => ['title' => 'Sans segment', 'slug' => '']],
        ]], ['media' => [['id' => 5, 'file_name' => 'page-import-columns.jpg']]]);

        self::assertSame([], $report->warnings());
        $pages = $this->getService(PageRows::class);
        $page = $this->pageTitled($locale, 'Page des colonnes');
        $texts = $pages->textsIn($page->id, $locale);

        self::assertSame([0, 4, 1, 'default', 0, null, 0, '{"champ":"valeur"}', (int) $image->getId()], [
            $page->parent, $page->position, $page->visible, $page->pageType, $page->model, $page->contentKind, $page->titleBand, $page->fields, $page->imageId,
        ]);
        self::assertNotNull($page->tagId, 'The tag of the file is brought in.');
        self::assertSame('2026-03-04 10:20:30', $page->publishAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame('2026-09-05 11:21:31', $page->unpublishAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertNull($page->deletedAt);
        self::assertSame('2026-06-10 08:00:00', $page->createdAt?->format('Y-m-d H:i:s'), 'Stamped with the clock of the core.');
        self::assertSame('2026-06-10 08:00:00', $page->updatedAt?->format('Y-m-d H:i:s'));
        self::assertSame([
            'Page des colonnes', '<p>Résumé des colonnes</p>', '<p>Description des colonnes</p>', 'Titre méta', 'Description méta', 'Titre social', 'Description sociale',
            (int) $image->getId(), 'summary', 'https://example.test/colonnes', 1, 1, '{"langue":"texte"}',
        ], [
            $texts->title, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription, $texts->ogTitle, $texts->ogDescription,
            $texts->ogImageId, $texts->twitterCard, $texts->canonical, $texts->noindex, $texts->nofollow, $texts->translatedFields,
        ]);
        self::assertSame('Adresse-Fixe/Des-Colonnes', $texts->fixedUrl, 'Trimmed, as typed.');
        self::assertSame('adresse-fixe/des-colonnes', (new TheliaPageAddresses())->current($page->id, $locale), 'A fixed address is the address.');

        $content = $this->getService(PageContentRows::class)->find($page->id, $locale);
        self::assertNotNull($content);
        self::assertSame([$document, '<p>Brouillon</p>', $published, '<p>En ligne des colonnes</p>', 0], [$content->draftDocument, $content->draftHtml, $content->publishedDocument, $content->publishedHtml, $content->draftVersion]);
        self::assertSame('2026-03-04 10:20:30', $content->publishedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame('2026-04-05 12:00:00', $content->updatedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'The date of the last update the file carries.');
        $searched = $this->getService(PageSearchRows::class)->textOf($page->id, $locale);
        self::assertSame('Page des colonnes En ligne des colonnes', $searched, 'The index is the title and the plain text of what is online.');

        $hidden = $this->pageTitled($locale, 'Page cachée par le fichier');
        self::assertSame(0, $hidden->visible, 'What the file hides stays hidden.');

        $dated = $this->pageTitled($locale, 'Datée par sa publication');
        $datedContent = $this->getService(PageContentRows::class)->find($dated->id, $locale);
        self::assertSame('2026-05-06 07:08:09', $datedContent?->updatedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'No update date in the file: the publication one.');
        self::assertSame('Datée par sa publication Mot du texte publié', $this->getService(PageSearchRows::class)->textOf($dated->id, $locale));

        $draft = $this->pageTitled($locale, 'Brouillon seul');
        self::assertNull($this->getService(PageSearchRows::class)->textOf($draft->id, $locale), 'An unpublished page is not in the search.');
        self::assertSame('2026-06-10 08:00:00', $this->getService(PageContentRows::class)->find($draft->id, $locale)?->updatedAt?->format('Y-m-d H:i:s'), 'Neither dates: now.');

        $addresses = new TheliaPageAddresses();
        self::assertSame('sans-segment', $addresses->current($this->pageTitled($locale, 'Sans segment')->id, $locale), 'An empty slug is no slug: the title gives the address.');
        self::assertSame('datee-par-sa-publication', $addresses->current($dated->id, $locale));
    }

    public function testAKeptPageGivesItsIdToThePagesUnderItAndAReplacedPageKeepsItsBandWhenTheFileSaysNothing(): void
    {
        $locale = $this->locale();
        $parent = $this->createPage('Parent gardé');
        $this->getService(PageRows::class)->saveSettings((int) $parent->getId(), new PageSettings(0, 'default', 1, 0, null, null, null, null, null, null));

        $this->import([
            ['uid' => 'kept-parent', 'parent' => null, 'translations' => [$locale => ['title' => 'Parent gardé', 'slug' => 'parent-garde']]],
            ['uid' => 'new-child', 'parent' => 'kept-parent', 'translations' => [$locale => ['title' => 'Enfant du parent gardé', 'slug' => 'enfant-du-parent-garde']]],
        ]);

        self::assertSame((int) $parent->getId(), $this->pageTitled($locale, 'Enfant du parent gardé')->parent, 'The page the file calls kept-parent is the one the site holds.');
        self::assertSame(0, $this->getService(PageRows::class)->find((int) $parent->getId())?->titleBand, 'A kept page is left as it was.');

        $this->import([['uid' => 'kept-parent', 'parent' => null, 'translations' => [$locale => ['title' => 'Parent gardé', 'slug' => 'parent-garde']]]], options: new ImportOptions(replace: true));

        self::assertSame(0, $this->getService(PageRows::class)->find((int) $parent->getId())->titleBand, 'A file written before the setting existed keeps the band the page has.');
    }

    public function testTheModelOfATypeStaysTheModelWhenItIsReplacedAndASecondOneIsAnOrdinaryPage(): void
    {
        $locale = $this->locale();
        $first = $this->import([['uid' => 'the-model', 'parent' => null, 'model' => true, 'page_type' => 'imported-kind', 'translations' => [$locale => ['title' => 'Le modèle', 'slug' => 'le-modele']]]]);
        self::assertStringNotContainsString('already has one', implode(' ', $first->warnings()));
        $model = $this->pageTitled($locale, 'Le modèle');
        self::assertSame(1, $model->model);

        $again = $this->import([['uid' => 'the-model', 'parent' => null, 'model' => true, 'page_type' => 'imported-kind', 'translations' => [$locale => ['title' => 'Le modèle', 'slug' => 'le-modele']]]], options: new ImportOptions(replace: true));

        self::assertStringNotContainsString('already has one', implode(' ', $again->warnings()), 'The model the site has is the page of the file: no warning.');
        self::assertSame([1, 0], [$this->getService(PageRows::class)->find($model->id)?->model, $this->getService(PageRows::class)->find($model->id)?->visible], 'Still the model, never online.');

        $ordinary = $this->createPage('Page ordinaire du même type');
        $this->getService(PageRows::class)->saveSettings((int) $ordinary->getId(), new PageSettings(0, 'imported-kind', 1, 1, null, null, null, null, null, null));
        $second = $this->import([['uid' => 'second-model', 'parent' => null, 'model' => true, 'page_type' => 'imported-kind', 'translations' => [$locale => ['title' => 'Page ordinaire du même type', 'slug' => 'page-ordinaire-du-meme-type']]]], options: new ImportOptions(replace: true));

        self::assertStringContainsString('already has one here', implode(' ', $second->warnings()), 'A type has one model.');
        self::assertSame(0, $this->getService(PageRows::class)->find((int) $ordinary->getId())?->model, 'The page that holds the address stays an ordinary page.');
    }

    public function testASecondZoneOfTheFileIsNeitherOnlineNorGivenTheKindOfTheZone(): void
    {
        $locale = $this->locale();
        $zone = static fn (string $uid, string $title): array => ['uid' => $uid, 'parent' => null, 'zone' => true, 'visible' => true, 'translations' => [$locale => ['title' => $title]]];

        $report = $this->import([$zone('zone-one', 'Première zone du fichier'), $zone('zone-two', 'Seconde zone du fichier')]);

        self::assertStringContainsString('imported as an ordinary draft page', implode(' ', $report->warnings()));
        $second = $this->pageTitled($locale, 'Seconde zone du fichier');
        self::assertSame([0, 0, null], [$second->visible, $second->model, $second->contentKind], 'A draft page of the site, hidden as the file wrote it online or not, with no kind.');
    }

    public function testAPageInTheBinAndAContentOfAKindAreNeverThePageAFileIsReadOnto(): void
    {
        $locale = $this->locale();
        $binned = $this->createPage('Page dans la corbeille');
        $addresses = new TheliaPageAddresses();
        $address = $addresses->current((int) $binned->getId(), $locale);
        self::assertNotNull($address);
        // Binned by hand: the bin of the writer would take the address with it.
        $this->getPropelConnection()->exec(\sprintf('UPDATE cms_page SET deleted_at = NOW() WHERE id = %d', $binned->getId()));
        $kind = $this->kindOfAnother();

        $report = $this->import([
            ['uid' => 'wants-the-binned', 'parent' => null, 'translations' => [$locale => ['title' => 'Prend la place de la corbeille', 'slug' => $address]]],
            ['uid' => 'wants-the-kind', 'parent' => null, 'translations' => [$locale => ['title' => 'Prend la place du contenu', 'fixed_url' => 'adresse-du-contenu-de-genre']]],
        ], options: new ImportOptions(replace: true));

        self::assertSame(2, $report->createdCounts()['pages'] ?? 0, 'Both are new pages: replacing neither the page in the bin nor the content of a kind.');
        self::assertNotNull($this->getService(PageRows::class)->find((int) $binned->getId())?->deletedAt, 'The page in the bin is as it was.');
        self::assertSame(0, $this->getService(PageRows::class)->find($kind)?->visible);
        self::assertSame(2, $this->getService(PageRows::class)->find($kind)->model, 'The content of a kind is a content of a kind still.');
    }

    public function testAnAddressTheSiteRefusesKeepsThePageUnderAnAddressOfItsTitleWithAWarning(): void
    {
        $locale = $this->locale();
        // An address another object of the site answers on: a product, by hand.
        $taken = 'adresse-prise-par-un-produit';
        $this->getPropelConnection()->exec(\sprintf("INSERT INTO rewriting_url (url, redirected, view, view_id, view_locale, created_at, updated_at) VALUES ('%s', NULL, 'product', 987654, '%s', NOW(), NOW())", $taken, $locale));

        $report = $this->import([[
            'uid' => 'reserved',
            'parent' => null,
            'translations' => [$locale => [
                'title' => 'Page à l’adresse réservée',
                'slug' => 'page-a-l-adresse-reservee',
                'fixed_url' => $taken,
                'chapo' => '<p>Résumé gardé</p>',
                'noindex' => true,
                'nofollow' => true,
            ]],
        ]]);

        self::assertStringContainsString('could not keep its address in '.$locale, implode(' ', $report->warnings()));
        $page = $this->pageTitled($locale, 'Page à l’adresse réservée');
        $texts = $this->getService(PageRows::class)->textsIn($page->id, $locale);

        self::assertNull($texts->fixedUrl, 'The refused fixed address is taken off.');
        self::assertSame(['<p>Résumé gardé</p>', 1, 1], [$texts->chapo, $texts->noindex, $texts->nofollow], 'The rest of the texts is kept.');
        self::assertSame('page-a-l-adresse-reservee', (new TheliaPageAddresses())->current($page->id, $locale), 'The page has an address, derived from its title.');
    }

    public function testAHeldPageKeepsItsChosenSegmentWhenTheFileFindsItByAFixedAddressAndGivesNoSlug(): void
    {
        $locale = $this->locale();
        $page = $this->createPage('About us');
        $id = (int) $page->getId();
        $this->getService(PageRows::class)->writeSlug($id, $locale, 'who-we-are');
        $fixed = 'a-propos-fixe';
        (new TheliaPageAddresses())->write($id, $locale, $fixed);

        $this->import([['uid' => 'held', 'parent' => null, 'translations' => [$locale => ['title' => 'About us', 'fixed_url' => $fixed]]]], options: new ImportOptions(replace: true));

        $texts = $this->getService(PageRows::class)->textsIn($id, $locale);
        self::assertSame('who-we-are', $texts->slug, 'The segment chosen by hand is the stored one, the file gave none.');
        self::assertSame($fixed, (new TheliaPageAddresses())->current($id, $locale));
    }

    public function testAHeldPageWhoseNewAddressIsRefusedTakesTheAddressAndTheSegmentOfItsTitle(): void
    {
        $locale = $this->locale();
        $page = $this->createPage('About us');
        $id = (int) $page->getId();
        $this->getService(PageRows::class)->writeSlug($id, $locale, 'who-we-are');
        $held = (new TheliaPageAddresses())->current($id, $locale);
        self::assertNotNull($held);
        $this->getPropelConnection()->exec(\sprintf("INSERT INTO rewriting_url (url, redirected, view, view_id, view_locale, created_at, updated_at) VALUES ('adresse-prise-par-un-autre', NULL, 'product', 987653, '%s', NOW(), NOW())", $locale));
        $other = 'en_US' === $locale ? 'fr_FR' : 'en_US';
        $this->getService(PageRows::class)->writeTexts($id, new \OpenStudio\CmsBundle\Page\Storage\StoredPageTexts($other, title: 'Qui sommes-nous', slug: 'segment-choisi-a-la-main'), null);

        $report = $this->import([['uid' => 'held', 'parent' => null, 'translations' => [
            $locale => ['title' => 'About us', 'slug' => $held],
            $other => ['title' => 'Qui sommes-nous', 'fixed_url' => 'adresse-prise-par-un-autre'],
        ]]], options: new ImportOptions(replace: true));

        self::assertStringContainsString('could not keep its address in '.$other, implode(' ', $report->warnings()));
        $rows = $this->getService(PageRows::class);
        // Measured: after the fallback the address and the segment are those of the title, the segment chosen by hand is gone either way.
        self::assertSame('qui-sommes-nous', $rows->textsIn($id, $other)->slug);
        self::assertSame('qui-sommes-nous', (new TheliaPageAddresses())->current($id, $other));
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @param array<string, mixed>       $more
     */
    private function import(array $pages, array $more = [], ImportOptions $options = new ImportOptions()): ImportReport
    {
        return $this->getService(SiteImporter::class)->import(SiteDocument::fromArray([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'module_version' => '2.3.1',
            'locales' => [$this->locale()],
            ...$more,
            'pages' => $pages,
        ]), $options);
    }

    private function pageTitled(string $locale, string $title): StoredPage
    {
        $id = (int) $this->getPropelConnection()->query(\sprintf("SELECT MAX(id) FROM cms_page_i18n WHERE locale = '%s' AND title = %s", $locale, $this->getPropelConnection()->quote($title)))->fetchColumn();
        self::assertGreaterThan(0, $id, \sprintf('The page "%s" was imported.', $title));

        return $this->getService(PageRows::class)->find($id) ?? self::fail('The page is stored.');
    }

    /**
     * A content of a kind that holds an address, which no code of the module gives it: the address of its page, written by hand.
     */
    private function kindOfAnother(): int
    {
        $id = $this->getService(PageRows::class)->create(new \OpenStudio\CmsBundle\Page\Storage\NewPage(visible: 0, model: 2, contentKind: 'header'));
        $this->getService(PageRows::class)->writeTexts($id, new \OpenStudio\CmsBundle\Page\Storage\StoredPageTexts($this->locale(), title: 'Contenu de genre adressé'), null);
        (new TheliaPageAddresses())->write($id, $this->locale(), 'adresse-du-contenu-de-genre');

        return $id;
    }
}
