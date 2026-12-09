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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Locale\Languages;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\Admin;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the copy of a page keeps of its contents (lot J2b1): the draft of each language, or what is online when the
 * language has no draft; the mark that goes with it; the author is the one who copies; a translation stays a
 * translation of the copy of its source, with the header of that copy; nothing of the copy is online.
 */
final class PageContentCopyTest extends CmsIntegrationTestCase
{
    private Admin $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = (new FixtureFactory($this->getPropelConnection()))->admin();
        $session = $this->getService(RequestStack::class)->getMainRequest()?->getSession();
        self::assertInstanceOf(Session::class, $session);
        $session->setAdminUser($this->author);
    }

    public function testACopyKeepsTheDraftOfEachLanguageOrWhatIsOnlineWhenThereIsNone(): void
    {
        $first = $this->locale();
        $second = $this->otherLocale($first);
        $contents = new PropelPageContentRows();
        $source = $this->createPage('Source');
        $id = (int) $source->getId();
        $contents->saveDraft($id, $first, 'draft-1', '<p>draft 1</p>', 55, '{"d":1}', 7);
        $contents->publish($id, $first, new ContentSnapshot('online-1', '<p>online 1</p>', '{"p":1}'));
        $contents->publish($id, $second, new ContentSnapshot('online-2', '<p>online 2</p>', '{"p2":1}'));
        $contents->followSource($id, $second, $first, 'a-plain-fingerprint');
        $freshness = $this->getService(TranslationFreshness::class);
        $freshness->record($this->getService(ContentTargets::class)->forPage((int) $source->getId(), $first), $second, $freshness->source(Document::richText('<h2>x</h2>'), ['title' => 'Header of the source']));
        $recorded = (string) $contents->find($id, $first)?->sourceFingerprint;

        $copy = CmsPageQuery::create()->findPk($this->writer()->duplicate((int) $source->getId(), $first, '(copy)'));
        $copyId = (int) $copy->getId();

        self::assertSame([$first, $second], $contents->locales($copyId), 'Every language of the source, in its order.');

        $one = $contents->find($copyId, $first);
        self::assertSame('draft-1', $one?->draftDocument);
        self::assertSame('<p>draft 1</p>', $one->draftHtml);
        self::assertSame('{"d":1}', $one->draftProvenance, 'The mark of the draft goes with the draft.');
        self::assertSame((int) $this->author->getId(), $one->draftUpdatedBy, 'The author of the copy is the one who copies.');
        self::assertSame(0, $one->draftVersion);
        self::assertSame($second, $one->translatedFrom, 'A translation stays a translation.');
        $copiedTexts = (new PropelPageRows())->textsIn($copyId, $second);
        $expected = $freshness->withHeader($recorded, (new PageHeader($copiedTexts->title, $copiedTexts->chapo, $copiedTexts->description, $copiedTexts->ogTitle, $copiedTexts->ogDescription))->byColumn());
        self::assertNotSame($recorded, $expected, 'The header of the copy is not the one of the source.');
        self::assertSame($expected, $one->sourceFingerprint, 'A translation of the copy of its source: the header of the copy.');
        self::assertNull($one->publishedAt, 'Nothing of a copy is online.');
        self::assertNull($one->publishedDocument);

        $two = $contents->find($copyId, $second);
        self::assertSame('online-2', $two?->draftDocument, 'No draft: what is online becomes the draft.');
        self::assertSame('<p>online 2</p>', $two->draftHtml);
        self::assertSame('{"p2":1}', $two->draftProvenance, 'The mark of what was online.');
        self::assertSame((int) $this->author->getId(), $two->draftUpdatedBy);
        self::assertNull($two->translatedFrom, 'What followed a source through the published version follows nothing in the copy.');
        self::assertNull($two->sourceFingerprint);
        self::assertNull($two->publishedAt);

        self::assertNotNull((new TheliaPageAddresses())->current($copyId, $first), 'The address of the language the copy has a title in.');

        $original = $contents->find($id, $first);
        self::assertSame('draft-1', $original?->draftDocument, 'The source keeps its own.');
        self::assertSame('online-1', $original->publishedDocument);
    }

    public function testACopyOfAPageWithAContentThatHoldsAPublishedMarkOnlyKeepsIt(): void
    {
        $first = $this->locale();
        $contents = new PropelPageContentRows();
        $source = $this->createPage('Source with a mark');
        $id = (int) $source->getId();
        $contents->saveDraft($id, $first, 'doc', '<p>doc</p>', null, null, 1);
        $contents->publish($id, $first, new ContentSnapshot('doc', '<p>doc</p>', '{"online":1}'));

        $copy = CmsPageQuery::create()->findPk($this->writer()->duplicate((int) $source->getId(), $first, '(copy)'));

        self::assertNull($contents->find((int) $copy->getId(), $first)?->draftProvenance, 'A draft without a mark stays without, whatever is online.');
    }

    public function testAFingerprintWithNoSourceLanguageIsCopiedAsItIs(): void
    {
        $first = $this->locale();
        $second = $this->otherLocale($first);
        $contents = new PropelPageContentRows();
        $source = $this->createPage('Source without a language');
        $id = (int) $source->getId();
        $freshness = $this->getService(TranslationFreshness::class);
        $freshness->record($this->getService(ContentTargets::class)->forPage((int) $source->getId(), $first), $second, $freshness->source(Document::richText('<h2>x</h2>'), ['title' => 'Header of the source']));
        $recorded = (string) $contents->find($id, $first)?->sourceFingerprint;
        $this->getPropelConnection()->prepare('UPDATE cms_page_content SET translated_from = NULL WHERE page_id = ? AND locale = ?')->execute([$id, $first]);

        $copy = CmsPageQuery::create()->findPk($this->writer()->duplicate((int) $source->getId(), $first, '(copy)'));

        $row = $contents->find((int) $copy->getId(), $first);
        self::assertNotSame('', $recorded);
        self::assertNull($row?->translatedFrom);
        self::assertSame($recorded, $row->sourceFingerprint, 'Nothing to follow: nothing recomputed.');
    }

    private function otherLocale(string $locale): string
    {
        foreach ($this->getService(Languages::class)->active() as $language) {
            if ($language->locale !== $locale) {
                return $language->locale;
            }
        }

        self::fail('The shop of the tests has a second language.');
    }
}
