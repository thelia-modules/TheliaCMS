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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Model\Lang;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * A section saved by its manual form keeps the pictures it holds, tagged for
 * the CMS or not: only an id that is new is checked against the library of
 * the CMS.
 */
final class SectionImageKeptTest extends AdminScreenTestCase
{
    private const string FORM = 'cms_section_cards';

    protected function setUp(): void
    {
        parent::setUp();

        $this->getService(SiteComponentRepository::class)->save((new SiteComponentValidator())->validate(new SiteComponent(
            'CardPicture',
            'Card picture',
            'A picture and a list of cards with a picture.',
            [
                ['name' => 'image', 'type' => 'image', 'label' => 'Picture'],
                ['name' => 'items', 'type' => 'items', 'label' => 'Cards', 'min' => 1, 'max' => 4, 'items' => [['name' => 'title', 'type' => 'text', 'label' => 'Title'], ['name' => 'image', 'type' => 'image', 'label' => 'Picture']]],
            ],
            ['image' => null, 'items' => [['title' => 'One', 'image' => null]]],
            '<div>{{ props.image }}{% for row in props.items %}{{ row.title }}{{ row.image }}{% endfor %}</div>',
        )), SiteComponentRepository::STATUS_READY);
    }

    /**
     * Sabotage expected to turn it red: drop the `$stored` test from `imageFrom()` in `SectionFormBuilder`.
     */
    public function testAPictureThatIsNotTaggedForTheCmsSurvivesAnUntouchedSave(): void
    {
        $outside = $this->image('Loaded by an import', false);
        $inRow = $this->image('Card picture', false);
        $page = $this->pageWith($outside->getId(), $inRow->getId());

        $form = $this->dialog($page)->filter('form[data-cms-section-form]')->form();

        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));

        $props = $this->draftProps($page);

        self::assertSame($outside->getId(), $props['image'], 'The picture of the section is still there.');
        self::assertSame($inRow->getId(), $props['items'][0]['image'], 'And the picture of its row.');
    }

    public function testAPictureTheSectionDoesNotHoldYetIsStillCheckedAgainstTheLibraryOfTheCms(): void
    {
        $outside = $this->image('Loaded by an import', false);
        $mine = $this->image('Chosen in the library', true);
        $typed = $this->image('Typed by hand', false);
        $page = $this->pageWith($outside->getId(), null);

        $form = $this->dialog($page)->filter('form[data-cms-section-form]')->form();
        $values = $form->getPhpValues();
        $values[self::FORM]['image'] = (string) $typed->getId();
        $values[self::FORM]['items'][0]['image'] = (string) $mine->getId();

        self::assertSame(302, $this->send('POST', $form->getUri(), $values));

        $props = $this->draftProps($page);

        self::assertNull($this->zeroToNull($props['image'] ?? null), 'An id typed by hand that the CMS does not own is dropped.');
        self::assertSame($mine->getId(), $props['items'][0]['image'], 'An image of the library of the CMS is accepted.');
    }

    private function zeroToNull(mixed $id): mixed
    {
        return null === $id || 0 === $id ? null : $id;
    }

    private function pageWith(?int $imageId, ?int $rowImageId): CmsPage
    {
        $page = $this->createPage('Cards', published: false);
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(CmsPageWriter::class)->saveContent($page->getId(), $this->locale(), new Document([
            new Section('cards', 'Site:CardPicture', ['image' => $imageId, 'items' => [['title' => 'One', 'image' => $rowImageId]]]),
        ]));

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    private function draftProps(CmsPage $page): array
    {
        $content = CmsPageContentQuery::create()->filterByPageId($page->getId())->filterByLocale($this->locale())->findOne();

        return Document::fromJson($content?->getDraftDocument())?->section('cards')->props ?? [];
    }

    private function dialog(CmsPage $page): Crawler
    {
        return $this->screen(\sprintf('/admin/cms/pages/%d/content?edit_language_id=%d', $page->getId(), Lang::getDefaultLanguage()->getId()))
            ->filter('[data-testid="cms-section-edit-cards"]');
    }

    private function image(string $title, bool $tagged): LibraryImage
    {
        $image = (new LibraryImage())->setFileName(bin2hex(random_bytes(6)).'.jpg')->setWidth(800)->setHeight(600)->setDecorative(0);
        $image->setLocale($this->locale())->setTitle($title);
        $image->save();

        if ($tagged) {
            $this->getService(CmsMediaLibrary::class)->tag($image->getId());
        }

        return $image;
    }
}
