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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * A page saved from the form (`PageForm`) and the id, no model in hand: what the table holds is what the form is
 * compared with, to know whether the links to the page (menus, breadcrumbs of the pages under it) have to follow.
 *
 * The pages under a page are the witness: their cache entry is dropped when the page presence changed, and not when
 * only its content did.
 */
final class PageFormSaveTest extends CmsIntegrationTestCase
{
    /** @var \ArrayObject<int, string> the cache tags purged since the last reset */
    private \ArrayObject $purged;

    private CmsPageWriter $writer;

    private CmsPage $page;

    private CmsPage $child;

    protected function setUp(): void
    {
        parent::setUp();

        $this->page = $this->createPage('Nos ateliers');
        $this->child = $this->createPage('Poterie', parent: (int) $this->page->getId());
        $this->purged = new \ArrayObject();
        $purged = $this->purged;
        $purger = new class($purged) implements CachePurgerInterface {
            /** @param \ArrayObject<int, string> $purged */
            public function __construct(private readonly \ArrayObject $purged)
            {
            }

            public function purge(array $tags): void
            {
                foreach ($tags as $tag) {
                    $this->purged->append($tag);
                }
            }
        };
        $this->writer = $this->writerPurgingWith($purger);
    }

    public function testASaveOfWhatTheTableHoldsLeavesThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form());

        $this->assertContentChangedOnly();
    }

    public function testAnotherSettingThanThePresenceLeavesThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form(titleBand: 0, chapo: '<p>Un chapeau</p>', metaTitle: 'Un titre', noindex: 1));

        $this->assertContentChangedOnly();
    }

    public function testAVisibilityChangedDropsThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form(visible: 0));

        $this->assertPresenceChanged();
    }

    public function testAPublicationDateSetDropsThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form(publishAt: new \DateTimeImmutable('2031-05-01 10:00:00')));

        $this->assertPresenceChanged();
    }

    public function testAnEndDateSetDropsThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form(unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:00')));

        $this->assertPresenceChanged();
    }

    public function testADateMovedByASecondDropsThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form(publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'), unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:00')));
        $this->purged->exchangeArray([]);

        $this->save('Nos ateliers', $this->form(publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'), unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:01')));
        self::assertContains(CacheTags::page((int) $this->child->getId()), $this->purged->getArrayCopy(), 'A window ending a second later is another window.');
        $this->purged->exchangeArray([]);

        $this->save('Nos ateliers', $this->form(publishAt: new \DateTimeImmutable('2031-05-01 10:00:01'), unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:01')));
        self::assertContains(CacheTags::page((int) $this->child->getId()), $this->purged->getArrayCopy(), 'A window starting a second later is another window.');
    }

    public function testTheSameWindowSavedAgainLeavesThePagesUnderIt(): void
    {
        $form = $this->form(publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'), unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:00'));
        $this->save('Nos ateliers', $form);
        $this->purged->exchangeArray([]);

        $this->save('Nos ateliers', $form);

        $this->assertContentChangedOnly();
    }

    public function testATitleChangedDropsThePagesUnderIt(): void
    {
        $this->save('Nos stages', $this->form());

        $this->assertPresenceChanged();
    }

    public function testATitleWrittenInALanguageThePageHasNoRowFor(): void
    {
        $other = $this->secondLocale();

        $this->save('Nos ateliers', $this->form(), $other);
        // The address stays (it is a row of the addresses) and the texts of the language are gone: no row.
        $this->getPropelConnection()->prepare('DELETE FROM cms_page_i18n WHERE id = ? AND locale = ?')->execute([$this->page->getId(), $other]);

        // The same words as before: the language holds nothing to equal them.
        $this->save('Nos ateliers', $this->form(), $other);
        $this->assertPresenceChanged();

        $this->save('Nos ateliers', $this->form(), $other);
        $this->assertContentChangedOnly();
    }

    public function testNoFormKeepsWhatTheTableHoldsAndLeavesThePagesUnderIt(): void
    {
        $this->save('Nos ateliers', $this->form(visible: 0, chapo: '<p>Gardé</p>', publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'), titleBand: 0));
        $this->purged->exchangeArray([]);

        $id = $this->writer->saveDraft((int) $this->page->getId(), $this->locale(), new PageDraft(title: 'Nos ateliers'));

        self::assertSame((int) $this->page->getId(), $id);
        $stored = $this->getService(PageRows::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame(0, $stored->visible);
        self::assertSame(0, $stored->titleBand);
        self::assertSame('2031-05-01 10:00:00', $stored->publishAt?->format('Y-m-d H:i:s'));
        self::assertSame('<p>Gardé</p>', $this->getService(PageRows::class)->textsIn($id, $this->locale())->chapo);
        $this->assertContentChangedOnly();
    }

    public function testNoFormStillDropsThePagesUnderItWhenTheTitleChanged(): void
    {
        $this->writer->saveDraft((int) $this->page->getId(), $this->locale(), new PageDraft(title: 'Nos stages'));

        $this->assertPresenceChanged();
    }

    public function testANewPageWithNoFormStartsFromTheDefaultsOfANewPage(): void
    {
        $id = $this->writer->saveDraft(null, $this->locale(), new PageDraft(title: 'Une page'));

        $stored = $this->getService(PageRows::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame([0, 'default', 1, 1, 0, null, null], [$stored->parent, $stored->pageType, $stored->visible, $stored->titleBand, $stored->model, $stored->imageId, $stored->tagId]);
        self::assertSame('Une page', $this->getService(PageRows::class)->textsIn($id, $this->locale())->title);
    }

    public function testANewPageIsCreatedWithTheValuesOfTheForm(): void
    {
        $types = $this->getService(PageTypeWriter::class);
        $types->saveField('form-recipe', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $tag = $this->getService(PageTagWriter::class)->add('Atelier');

        $id = $this->writer->saveDraft(null, $this->locale(), new PageDraft(title: 'Une page', fields: ['servings' => 4]), new PageForm(
            parent: (int) $this->page->getId(),
            pageType: 'form-recipe',
            visible: 0,
            titleBand: 0,
            imageId: 4242,
            tagId: (int) $tag->id,
            publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'),
            unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:00'),
            chapo: '<p>Un chapeau</p>',
            twitterCard: 'summary',
            noindex: 1,
        ));

        $stored = $this->getService(PageRows::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame(
            [(int) $this->page->getId(), 'form-recipe', 0, 0, 0, 4242, (int) $tag->id, '2031-05-01 10:00:00', '2032-05-01 10:00:00', '{"servings":4}'],
            [$stored->parent, $stored->pageType, $stored->visible, $stored->titleBand, $stored->model, $stored->imageId, $stored->tagId, $stored->publishAt?->format('Y-m-d H:i:s'), $stored->unpublishAt?->format('Y-m-d H:i:s'), $stored->fields],
        );
        $texts = $this->getService(PageRows::class)->textsIn($id, $this->locale());
        self::assertSame(['<p>Un chapeau</p>', 'summary', 1, 0], [$texts->chapo, $texts->twitterCard, $texts->noindex, $texts->nofollow]);
    }

    public function testANewModelIsCreatedAsTheModelOfItsType(): void
    {
        $id = $this->writer->saveDraft(null, $this->locale(), new PageDraft(title: 'Un modèle'), new PageForm(pageType: 'form-model-new', model: 1));

        self::assertSame(1, $this->getService(PageRows::class)->find($id)?->model);
    }

    public function testAFormWritesEveryColumnItCarries(): void
    {
        $tag = $this->getService(PageTagWriter::class)->add('Atelier');
        $parent = $this->createPage('Un parent');
        $id = (int) $this->page->getId();

        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', slug: $this->slugOf($this->locale())), new PageForm(
            parent: (int) $parent->getId(),
            pageType: 'default',
            visible: 0,
            titleBand: 0,
            imageId: 4242,
            tagId: (int) $tag->id,
            publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'),
            unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:00'),
            chapo: '<p>Chapeau</p>',
            description: '<p>Description</p>',
            metaTitle: 'Titre',
            metaDescription: 'Balise',
            ogTitle: 'Partage',
            ogDescription: 'Partagé',
            ogImageId: 4343,
            twitterCard: 'summary',
            canonical: 'https://example.com/atelier',
            noindex: 1,
            nofollow: 1,
        ));

        $stored = $this->getService(PageRows::class)->find($id);
        $texts = $this->getService(PageRows::class)->textsIn($id, $this->locale());
        self::assertNotNull($stored);
        self::assertSame([(int) $parent->getId(), 0, 0, 4242, (int) $tag->id, '2031-05-01 10:00:00', '2032-05-01 10:00:00'], [
            $stored->parent, $stored->visible, $stored->titleBand, $stored->imageId, $stored->tagId,
            $stored->publishAt?->format('Y-m-d H:i:s'), $stored->unpublishAt?->format('Y-m-d H:i:s'),
        ]);
        self::assertSame(
            ['Nos ateliers', '<p>Chapeau</p>', '<p>Description</p>', 'Titre', 'Balise', 'Partage', 'Partagé', 4343, 'summary', 'https://example.com/atelier', 1, 1],
            [$texts->title, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription, $texts->ogTitle, $texts->ogDescription, $texts->ogImageId, $texts->twitterCard, $texts->canonical, $texts->noindex, $texts->nofollow],
        );
    }

    public function testNoFormKeepsEveryColumn(): void
    {
        $tag = $this->getService(PageTagWriter::class)->add('Atelier');
        $id = (int) $this->page->getId();
        $parent = $this->createPage('Un parent');
        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', slug: $this->slugOf($this->locale())), new PageForm(
            parent: (int) $parent->getId(),
            visible: 0,
            titleBand: 0,
            imageId: 4242,
            tagId: (int) $tag->id,
            publishAt: new \DateTimeImmutable('2031-05-01 10:00:00'),
            unpublishAt: new \DateTimeImmutable('2032-05-01 10:00:00'),
            chapo: '<p>Chapeau</p>',
            description: '<p>Description</p>',
            metaTitle: 'Titre',
            metaDescription: 'Balise',
            ogTitle: 'Partage',
            ogDescription: 'Partagé',
            ogImageId: 4343,
            twitterCard: 'summary',
            canonical: 'https://example.com/atelier',
            noindex: 1,
            nofollow: 1,
        ));
        $before = $this->snapshot($id, $this->locale());
        self::assertSame(1, $before['texts']['noindex'], 'The form was written.');

        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers'));

        self::assertSame($before, $this->snapshot($id, $this->locale()));
    }

    public function testAMissingPageIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->writer->saveDraft(2_000_000_000, $this->locale(), new PageDraft(title: 'Nulle part'));
    }

    public function testAnEmptyTitleWrittenInALanguageThePageHasNoRowForIsAChange(): void
    {
        $other = $this->secondLocale();
        $this->save('Nos ateliers', $this->form(), $other);
        $this->getPropelConnection()->prepare('DELETE FROM cms_page_i18n WHERE id = ? AND locale = ?')->execute([$this->page->getId(), $other]);

        $this->save('', $this->form(), $other);

        $this->assertPresenceChanged();
    }

    public function testPartialValuesOfTheFieldsKeepTheOthersAndDropWhatTheTypeLacks(): void
    {
        $types = $this->getService(PageTypeWriter::class);
        $types->saveField('form-recipe', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $types->saveField('form-recipe', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $id = (int) $this->page->getId();
        $form = new PageForm(pageType: 'form-recipe');
        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', slug: $this->slugOf($this->locale()), fields: ['servings' => 4, 'tip' => 'Servir chaud.']), $form);

        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', fields: ['servings' => 6, 'colour' => 'rouge']), $form);

        self::assertSame('{"servings":6}', $this->getService(PageRows::class)->find($id)?->fields, 'The value left out is the language\'s, and the code the type lacks is dropped.');
        self::assertSame('{"tip":"Servir chaud."}', $this->getService(PageRows::class)->textsIn($id, $this->locale())->translatedFields, 'A value left out is kept.');

        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers'), $form);

        self::assertSame('{"servings":6}', $this->getService(PageRows::class)->find($id)?->fields, 'No values at all keep the page as it is.');
        self::assertSame('{"tip":"Servir chaud."}', $this->getService(PageRows::class)->textsIn($id, $this->locale())->translatedFields);
    }

    public function testASecondModelOfATypeIsRefusedWhateverThePageSavedIsNewOrNot(): void
    {
        SavedDraft::model($this->writer, 'form-model', $this->locale(), 'Modèle');
        $second = $this->createPage('Un second modèle');
        $this->getPropelConnection()->prepare("UPDATE cms_page SET model = 1, page_type = 'form-model' WHERE id = ?")->execute([$second->getId()]);

        try {
            $this->writer->saveDraft((int) $second->getId(), $this->locale(), new PageDraft(title: 'Nos ateliers'));
            self::fail('The type has a model already.');
        } catch (\LogicException) {
        }

        $this->expectException(\LogicException::class);
        $this->writer->saveDraft(null, $this->locale(), new PageDraft(title: 'Un autre'), new PageForm(pageType: 'form-model', model: 1));
    }

    public function testAMissingPageIsRefusedWhateverTheGestureIs(): void
    {
        foreach ([
            fn () => $this->writer->saveFields(2_000_000_000, $this->locale(), ['servings' => 1]),
        ] as $gesture) {
            try {
                $gesture();
                self::fail('A page that does not exist takes no value.');
            } catch (\InvalidArgumentException) {
            }
        }

        self::assertSame([], $this->writer->saveSeo(2_000_000_000, $this->locale(), ['meta_title' => '']), 'Nothing to write, nothing to find.');
    }

    public function testTheFieldsOfALanguageKeepTheValuesThatAreNotGiven(): void
    {
        $types = $this->getService(PageTypeWriter::class);
        $types->saveField('form-note', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $types->saveField('form-note', null, $this->locale(), ['code' => 'note', 'kind' => 'text', 'label' => 'Note', 'translated' => true]);
        $id = (int) $this->page->getId();
        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', slug: $this->slugOf($this->locale())), new PageForm(pageType: 'form-note'));

        $this->writer->saveFields($id, $this->locale(), ['tip' => 'Servir chaud.']);
        $this->writer->saveFields($id, $this->locale(), ['note' => 'Sans gluten.']);

        self::assertSame('{"tip":"Servir chaud.","note":"Sans gluten."}', $this->getService(PageRows::class)->textsIn($id, $this->locale())->translatedFields);
    }

    public function testAValueTheFieldRefusesIsNamedByItsLabelInTheLanguageOfTheSave(): void
    {
        $other = $this->secondLocale();
        $types = $this->getService(PageTypeWriter::class);
        $types->saveField('form-count', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $types->saveField('form-count', 'servings', $other, ['code' => 'servings', 'kind' => 'integer', 'label' => 'Servings']);
        $id = (int) $this->page->getId();

        foreach ([$this->locale() => 'Personnes', $other => 'Servings'] as $locale => $label) {
            try {
                $this->writer->saveDraft($id, (string) $locale, new PageDraft(title: 'Nos ateliers', fields: ['servings' => 'beaucoup']), new PageForm(pageType: 'form-count'));
                self::fail('The value is refused.');
            } catch (InvalidFieldsException $exception) {
                self::assertStringContainsString($label, $exception->problems[0]);
            }
        }
    }

    public function testASearchTextIsWrittenWhereThePageHoldsNoneAndNeverOverAnother(): void
    {
        $id = (int) $this->page->getId();
        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', slug: $this->slugOf($this->locale())), new PageForm(metaTitle: "  \t ", metaDescription: 'Écrit par une personne'));

        $written = $this->writer->saveSeo($id, $this->locale(), ['meta_title' => 'Proposé', 'meta_description' => 'Proposée']);

        self::assertSame(['meta_title'], $written, 'A title of blanks holds none; a description written is kept.');
        $texts = $this->getService(PageRows::class)->textsIn($id, $this->locale());
        self::assertSame(['Proposé', 'Écrit par une personne'], [$texts->metaTitle, $texts->metaDescription]);
    }

    public function testASearchTextOfBlanksIsReplacedAndAnEmptyProposalIsNotWritten(): void
    {
        $id = (int) $this->page->getId();
        $this->writer->saveDraft($id, $this->locale(), new PageDraft(title: 'Nos ateliers', slug: $this->slugOf($this->locale())), new PageForm(metaDescription: "\t  "));

        self::assertSame([], $this->writer->saveSeo($id, $this->locale(), ['meta_title' => '', 'meta_description' => '']), 'An empty proposal writes nothing.');
        self::assertSame(['meta_description'], $this->writer->saveSeo($id, $this->locale(), ['meta_title' => '', 'meta_description' => 'Proposée']));
        $texts = $this->getService(PageRows::class)->textsIn($id, $this->locale());
        self::assertSame([null, 'Proposée'], [$texts->metaTitle, $texts->metaDescription]);
    }

    /**
     * What the table holds of the page and of its texts, but the stamps of the last change.
     *
     * @return array{page: array<string, mixed>, texts: array<string, mixed>}
     */
    private function snapshot(int $id, string $locale): array
    {
        $page = get_object_vars($this->getService(PageRows::class)->find($id) ?? self::fail('No page.'));
        unset($page['updatedAt'], $page['updatedBy']);
        $page = array_map(static fn (mixed $value): mixed => $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s.u') : $value, $page);

        return ['page' => $page, 'texts' => get_object_vars($this->getService(PageRows::class)->textsIn($id, $locale))];
    }

    private function save(string $title, PageForm $form, ?string $locale = null): void
    {
        $this->purged->exchangeArray([]);
        $this->writer->saveDraft((int) $this->page->getId(), $locale ?? $this->locale(), new PageDraft(title: $title, slug: $this->slugOf($locale ?? $this->locale())), $form);
    }

    /**
     * The form of the page as the table holds it, with the columns given changed.
     */
    private function form(
        int $visible = 1,
        int $titleBand = 1,
        ?\DateTimeInterface $publishAt = null,
        ?\DateTimeInterface $unpublishAt = null,
        ?string $chapo = null,
        ?string $metaTitle = null,
        int $noindex = 0,
    ): PageForm {
        return new PageForm(
            visible: $visible,
            titleBand: $titleBand,
            publishAt: $publishAt,
            unpublishAt: $unpublishAt,
            chapo: $chapo,
            metaTitle: $metaTitle,
            noindex: $noindex,
        );
    }

    /**
     * The address kept: a save that moves the page is a presence change on its own.
     */
    private function slugOf(string $locale): ?string
    {
        return $this->getService(CmsUrlService::class)->slugOf((int) $this->page->getId(), $locale);
    }

    private function assertPresenceChanged(): void
    {
        self::assertContains(CacheTags::page((int) $this->child->getId()), $this->purged->getArrayCopy(), 'The pages under a page show its title and whether it is online.');
    }

    private function assertContentChangedOnly(): void
    {
        self::assertContains(CacheTags::page((int) $this->page->getId()), $this->purged->getArrayCopy());
        self::assertNotContains(CacheTags::page((int) $this->child->getId()), $this->purged->getArrayCopy(), 'Nothing the pages under it show changed.');
    }

    private function secondLocale(): string
    {
        $other = LangQuery::create()->filterByActive(true)->filterById(Lang::getDefaultLanguage()->getId(), Criteria::NOT_EQUAL)->orderById()->findOne();
        self::assertNotNull($other, 'The shop of the tests has a second active language.');

        return $other->getLocale();
    }
}
