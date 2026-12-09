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

use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagRepository;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\AdminLogQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\PropelPageTypeRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the services of the page types and of the tags do around their rows: the codes and the names they check or
 * normalize before the rows are asked, the texts they blank, what they leave in the log, the files and the instances
 * of the pages a deletion leaves behind. The rows themselves are held by the contracts of the ports.
 */
final class PageTaxonomyServicesTest extends CmsIntegrationTestCase
{
    public function testTheDefaultTypeExistsWithoutARow(): void
    {
        $this->getPropelConnection()->exec("DELETE FROM cms_page_type WHERE code = 'default'");

        self::assertTrue($this->types()->exists('default'));
        self::assertContains('default', $this->types()->codes());
    }

    public function testATypeWithoutARowIsAPlainTypeOfItsOwnCode(): void
    {
        self::assertSame('no-row-type', $this->types()->details('no-row-type')->title($this->locale()));
    }

    public function testACodeThatIsNotOneIsTheDefaultTypeWhenTheDetailsAreAsked(): void
    {
        self::assertSame('default', $this->types()->details('Bad Code')->title($this->locale()));
    }

    public function testTheFieldsOfACodeThatIsNotOneAreThoseOfTheDefaultType(): void
    {
        $this->typeWriter()->saveField('default', null, $this->locale(), ['code' => 'servings', 'kind' => 'text', 'label' => 'Couverts']);

        self::assertNotNull($this->types()->fieldsOf('Bad Code')->find('servings'));
        self::assertNotNull($this->types()->fieldsOf('default')->find('servings'));
    }

    public function testTheTextsOfATypeAreTrimmedAndTheBlankOnesAreLeftOut(): void
    {
        $rows = new PropelPageTypeRows();
        $rows->describe('texts-type', 'fr_FR', '  Recette  ', '   ', new \OpenStudio\CmsBundle\Page\Storage\PageTypeDescription(null, null, null, null));
        $rows->describe('texts-type', 'en_US', '', 'Seasonal  ', new \OpenStudio\CmsBundle\Page\Storage\PageTypeDescription(null, null, null, null));

        $details = $this->types()->details('texts-type');

        self::assertSame('Recette', $details->title('fr_FR'));
        self::assertNull($details->description('fr_FR'), 'A blank description is none.');
        self::assertSame('texts-type', $details->title('en_US'), 'A blank title is none: the code answers.');
        self::assertSame('Seasonal', $details->description('en_US'));
        self::assertSame('Recette', $this->types()->allDetails()['texts-type']->title('fr_FR'));
    }

    public function testDescribingBlanksTheTextsAndTrimsThem(): void
    {
        $this->typeWriter()->describe('described-type', 'fr_FR', '  Recette ', '   ', null, instructions: '   ');
        $this->typeWriter()->describe('described-type-2', 'fr_FR', 'x', ' Saison ', null, instructions: "  - court \n");

        $first = (new PropelPageTypeRows())->type('described-type');
        $second = (new PropelPageTypeRows())->type('described-type-2');

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame('Recette', $first->titleIn('fr_FR'));
        self::assertNull($first->descriptionIn('fr_FR'));
        self::assertNull($first->instructions);
        self::assertSame('Saison', $second->descriptionIn('fr_FR'));
        self::assertSame('- court', $second->instructions);
    }

    public function testDescribingACodeThatIsNotOneIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->typeWriter()->describe('../type', 'fr_FR', 'x', null, null);
    }

    public function testAddingATypeIsLoggedOnceWhateverHowManyTimesItIsAsked(): void
    {
        $this->inARequest();

        $this->typeWriter()->add('logged-type');
        $this->typeWriter()->add('logged-type');

        self::assertSame([['CREATE', 'Page type "logged-type" added']], $this->entries(CmsResources::SETTINGS, 'Page type "logged-type"'));
    }

    public function testDeletingATypeIsLogged(): void
    {
        $this->inARequest();
        $this->typeWriter()->add('deleted-type');

        $this->typeWriter()->delete('deleted-type');

        self::assertSame([['CREATE', 'Page type "deleted-type" added'], ['DELETE', 'Page type "deleted-type" deleted']], $this->entries(CmsResources::SETTINGS, 'Page type "deleted-type"'));
    }

    public function testTheFilesOfTheModelOfADeletedTypeAreRemoved(): void
    {
        $this->typeWriter()->add('files-type');
        $model = $this->createPage('Modèle');
        $model->setPageType('files-type')->setModel(1)->save();
        $storage = $this->getService(PageDocumentStorage::class);
        $file = $this->getService(PageDocumentWriter::class)->add((int) $model->getId(), [$this->upload()])->stored[0]->file;
        self::assertFileExists($storage->path($file));

        $this->typeWriter()->delete('files-type');

        self::assertFileDoesNotExist($storage->path($file));
        self::assertNull(CmsPageQuery::create()->findPk($model->getId()), 'The model goes with its type.');
    }

    public function testATagIsFoundWhateverTheSpacingOfTheNameAsked(): void
    {
        $tag = $this->tagWriter()->add('Recette d’été');

        self::assertSame($tag->id, $this->tags()->findByName('  recette   d’été ')?->id);
        self::assertNull($this->tags()->findByName('   '));
    }

    public function testATagIsAddedAndLogged(): void
    {
        $this->inARequest();

        $tag = $this->tagWriter()->add('Logged tag');
        $this->tagWriter()->add('logged tag');

        self::assertSame([['CREATE', 'Tag "Logged tag" added']], $this->entries(CmsResources::PAGE, 'Tag "Logged tag"', $tag->id));
    }

    public function testATagIsRenamedAndTheNameIsNormalizedAndLogged(): void
    {
        $this->inARequest();
        $tag = $this->tagWriter()->add('Ancien nom');

        $this->tagWriter()->rename($tag, '  Nouveau   nom ');

        self::assertSame('Nouveau nom', $this->tags()->find($tag->id)?->name);
        self::assertContains(['UPDATE', 'Tag "Ancien nom" renamed to "Nouveau nom"'], $this->entries(CmsResources::PAGE, 'Tag "Ancien nom"', $tag->id));
    }

    public function testATagIsNeverRenamedToAnEmptyName(): void
    {
        $tag = $this->tagWriter()->add('Gardé');

        try {
            $this->tagWriter()->rename($tag, '   ');
            self::fail('A tag was renamed to a blank name.');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame('Gardé', $this->tags()->find($tag->id)?->name);
    }

    public function testRecoloringATagReadsItAgainSoAStaleCopyChangesNothingTheTagHasAlready(): void
    {
        $tag = $this->tagWriter()->add('Recette', PageTagColor::of('#007040'));
        $this->tagged($tag);
        $purger = new RecordingCachePurger();
        $writer = $this->purgingWith(PageTagWriter::class, $purger);

        $writer->recolor($tag, PageTagColor::of('#d40e21'));
        $purger->purged = [];
        $writer->recolor($tag, PageTagColor::of('#d40e21'));

        self::assertSame([], $purger->purged, 'The tag handed over is stale: the color it holds is the one stored since.');
    }

    public function testRecoloringATagThatIsGoneChangesNothing(): void
    {
        $this->inARequest();
        $tag = $this->tagWriter()->add('Éphémère');
        $this->tagWriter()->delete($tag);
        $before = $this->entries(CmsResources::PAGE, 'Tag "Éphémère"', $tag->id);

        $this->tagWriter()->recolor($tag, PageTagColor::of('#d40e21'));

        self::assertSame($before, $this->entries(CmsResources::PAGE, 'Tag "Éphémère"', $tag->id));
        self::assertNull($this->tags()->find($tag->id));
    }

    public function testRecoloringATagRenamedSinceLogsItsCurrentName(): void
    {
        $this->inARequest();
        $tag = $this->tagWriter()->add('Avant');
        $this->tagWriter()->rename($tag, 'Après');

        $this->tagWriter()->recolor($tag, PageTagColor::of('#d40e21'));

        self::assertContains(['UPDATE', 'Tag "Après" recolored from none to #d40e21'], $this->entries(CmsResources::PAGE, 'Tag "Après"', $tag->id));
    }

    public function testDeletingATagLeavesTheInstancesOfItsPagesAgreeingWithTheDatabase(): void
    {
        // The tests run without the instance pool of Propel; a site runs with it, and shares the instances.
        Propel::enableInstancePooling();

        try {
            $tag = $this->tagWriter()->add('Détachée');
            $page = $this->tagged($tag);

            self::assertSame(1, $this->tagWriter()->delete($tag));

            self::assertNull($page->getTagId(), 'The instance this process holds is detached as the row is.');
        } finally {
            Propel::disableInstancePooling();
        }
    }

    public function testAnUnknownTagListsNoPageAndAnUntaggedPageIsNotOne(): void
    {
        $this->createPage('Sans étiquette');

        self::assertSame([], $this->published()->withTag('Étiquette que personne n’a', $this->locale()));
    }

    public function testTheCardsOfATagAreListedWhateverTheSpacingOfTheNameAsked(): void
    {
        $tag = $this->tagWriter()->add('Recette', PageTagColor::of('#007040'));
        $page = $this->tagged($tag);

        $cards = $this->published()->withTag('  recette ', $this->locale());

        self::assertSame([(int) $page->getId()], array_map(static fn ($card): int => $card->id, $cards));
        self::assertSame('Recette', $cards[0]->tag);
    }

    private function tagged(\OpenStudio\CmsBundle\Page\Storage\StoredTag $tag): \TheliaCMS\Model\CmsPage
    {
        $page = $this->createPage('Page de '.$tag->name);
        $page->setTagId($tag->id)->save();
        CmsPageTableMap::clearInstancePool();
        $held = CmsPageQuery::create()->findPk($page->getId());
        self::assertNotNull($held);

        return $held;
    }

    private function upload(): \Symfony\Component\HttpFoundation\File\UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cms-taxonomy-');
        file_put_contents($path, "notes\n");

        return new \Symfony\Component\HttpFoundation\File\UploadedFile($path, 'notes.txt', null, \UPLOAD_ERR_OK, test: true);
    }

    /** The administrator log only writes inside a request. */
    private function inARequest(): void
    {
        $stack = $this->getService(RequestStack::class);
        $stack->push(Request::create('/admin/cms'));
    }

    /**
     * @return list<array{string, string}> action, message
     */
    private function entries(string $resource, string $about, ?int $resourceId = null): array
    {
        $entries = [];

        foreach (AdminLogQuery::create()->filterByResource($resource)->orderById()->find() as $entry) {
            if (str_starts_with((string) $entry->getMessage(), $about) && (null === $resourceId || (int) $entry->getResourceId() === $resourceId)) {
                $entries[] = [(string) $entry->getAction(), (string) $entry->getMessage()];
            }
        }

        return $entries;
    }

    private function types(): PageTypeRepository
    {
        return $this->getService(PageTypeRepository::class);
    }

    private function typeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    private function tags(): PageTagRepository
    {
        return $this->getService(PageTagRepository::class);
    }

    private function tagWriter(): PageTagWriter
    {
        return $this->getService(PageTagWriter::class);
    }

    private function published(): PublishedPageRepository
    {
        return $this->getService(PublishedPageRepository::class);
    }
}
