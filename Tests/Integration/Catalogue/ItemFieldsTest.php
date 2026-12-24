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

namespace TheliaCMS\Tests\Integration\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\ItemTemplates;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentTarget;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Security\AccessManager;
use Thelia\Domain\Ai\AiGatewayInterface;
use Thelia\Model\Content;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\Admin\EmptyItemContentException;
use TheliaCMS\Model\CmsItemContentQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Preview\ItemPreviewLink;
use TheliaCMS\Tests\Integration\Form\ReadsTheAdminLog;
use TheliaCMS\Tests\Integration\Page\SavedDraft;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaCMS\Tests\Support\DepthRecordingPurger;
use TheliaCMS\Tests\Support\FakeAiGateway;
use Twig\Environment;

/**
 * The fields of the page template of a catalogue item: filled in on its content screen, saved in the draft, online with
 * the publication of a language, and read by a theme.
 */
final class ItemFieldsTest extends AdminScreenTestCase
{
    use ReadsTheAdminLog;

    private const string TYPE = 'fields-sheet';
    private const string FORM = '[data-testid="cms-content-fields"] form';
    private const string PUBLISH = '[data-testid="cms-content-publish"]';

    private FakeAiGateway $api;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api = new FakeAiGateway();
        static::getContainer()->set(AiGatewayInterface::class, $this->api);
        $types = $this->getService(PageTypeWriter::class);
        $types->add(self::TYPE);
        $types->applyTo(self::TYPE, PageTypeTargets::fromArray(['page', 'content']));
        $types->saveField(self::TYPE, null, $this->locale(), ['code' => 'duration', 'kind' => 'duration', 'label' => 'Durée']);
        $types->saveField(self::TYPE, null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Conseil', 'translated' => true]);
    }

    public function testAValueSavedWaitsForThePublication(): void
    {
        $content = $this->contentWith('Avant');
        $this->publish($content);
        self::assertSame([], $this->printed($content));

        $screen = $this->screen($this->url($content));
        self::assertStringContainsString('go online with the next publication', $screen->filter('[data-testid="cms-content-fields-live"]')->text());
        $this->beginActivityLog();
        self::assertSame(302, $this->fill($content, ['duration' => '90', 'tip' => 'Laisser sécher.']));

        self::assertStringContainsString('Fields of the content #'.$content->getId().' written in', implode("\n", array_column($this->activityLogged(), 'message')));
        self::assertSame([], $this->printed($content), 'Nothing changes on the site.');
        $screen = $this->screen($this->url($content));
        self::assertStringContainsString('next publication', $screen->filter('[data-testid="cms-builder-flash-success"]')->text());
        self::assertSame('90', $screen->filter(self::FORM)->form()->get('cms_page_fields[duration]')->getValue());
        self::assertStringContainsString('Modified since publication', $screen->html(), 'The screen says something waits.');

        $this->publish($content);

        self::assertSame([
            ['code' => 'duration', 'label' => 'Durée', 'value' => 90, 'text' => '1 h 30 min'],
            ['code' => 'tip', 'label' => 'Conseil', 'value' => 'Laisser sécher.', 'text' => 'Laisser sécher.'],
        ], $this->printed($content));
        self::assertStringNotContainsString('Modified since publication', $this->screen($this->url($content))->html());
    }

    public function testALanguageGoesOnlineWithItsValuesAndTheSharedOnes(): void
    {
        $content = $this->contentWith('Avant');
        $this->save($content, 'Before', 'xx_XX');
        $this->publish($content);
        $this->publish($content, 'xx_XX');
        $this->fields()->saveDraft(CatalogueItemType::Content, (int) $content->getId(), 'xx_XX', ['tip' => 'Let it dry.']);
        $this->fields()->saveDraft(CatalogueItemType::Content, (int) $content->getId(), $this->locale(), ['duration' => 30, 'tip' => 'Laisser sécher.']);

        $this->publish($content);

        self::assertSame(['30 min', 'Laisser sécher.'], array_column($this->printed($content), 'text'));
        self::assertSame(['duration'], array_column($this->printed($content, 'xx_XX'), 'code'), 'The shared value is online in both, the other waits for its language.');

        $this->getService(ContentWriter::class)->unpublish($this->target($content));

        self::assertSame([], $this->printed($content), 'A language taken offline shows no value.');
        self::assertSame(['duration'], array_column($this->printed($content, 'xx_XX'), 'code'));
    }

    public function testARequiredFieldLeftEmptyBlocksThePublicationAndIsNamed(): void
    {
        $this->require('weight', 'Poids');
        $content = $this->contentWith('Avant');
        self::assertSame(302, $this->fill($content, ['tip' => 'Laisser sécher.']), 'A draft is saved without it.');

        $this->client->request('GET', $this->url($content));
        self::assertSame(302, $this->submit($this->screen($this->url($content))->filter(self::PUBLISH)));

        self::assertStringContainsString('missing_fields=1', (string) $this->client->getResponse()->headers->get('Location'));
        $screen = $this->screen((string) $this->client->getResponse()->headers->get('Location'));
        self::assertStringContainsString('Poids', $screen->filter('[data-testid="cms-builder-flash-danger"]')->text());
        self::assertNotNull($screen->filter('[name="cms_page_fields[weight]"]')->attr('autofocus'));
        self::assertNull($this->publishedAt($content));

        $this->fill($content, ['weight' => '3']);
        $this->publish($content);

        self::assertNotNull($this->publishedAt($content));
    }

    public function testTheRefusalComesFromTheWriterItself(): void
    {
        $this->require('weight', 'Poids');
        $content = $this->contentWith('Avant');

        try {
            $this->publish($content);
            self::fail('A required field is empty.');
        } catch (MissingPageFieldsException $refusal) {
            self::assertSame(['Poids'], $refusal->labels);
            self::assertStringContainsString('The content #'.$content->getId(), $refusal->getMessage());
        }
    }

    public function testAnItemWithValuesAndNoSectionIsPublished(): void
    {
        $content = $this->content();
        self::assertSame('true', $this->screen($this->url($content))->filter(self::PUBLISH.' button[type="submit"]')->attr('aria-disabled'));
        $this->fill($content, ['duration' => '15']);

        $screen = $this->screen($this->url($content));
        self::assertNull($screen->filter(self::PUBLISH.' button[type="submit"]')->attr('aria-disabled'));
        self::assertSame(302, $this->submit($screen->filter(self::PUBLISH)));

        self::assertSame(['15 min'], array_column($this->printed($content), 'text'));
        self::assertSame('', $this->render("{{ cms_item_content('content', id) }}", $content));

        $this->fill($content, ['duration' => '']);
        self::assertSame(302, $this->submit($this->screen($this->url($content))->filter(self::PUBLISH)));
        self::assertStringContainsString('This content is empty', $this->screen($this->url($content))->filter('[data-testid="cms-builder-flash-danger"]')->text());
        self::assertSame(['15 min'], array_column($this->printed($content), 'text'), 'Refused: what is online stays.');
    }

    public function testASectionThatShowsNothingIsStillRefusedWithValues(): void
    {
        $content = $this->content();
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(ContentWriter::class)->saveContent($this->target($content), new Document([new Section('blank', 'cms:richtext', ['html' => ''])]));
        $this->fill($content, ['duration' => '15']);

        $this->expectException(EmptyItemContentException::class);

        $this->publish($content);
    }

    public function testAValueItsFieldRefusesComesBackInTheForm(): void
    {
        $content = $this->content();

        self::assertSame(422, $this->fill($content, ['duration' => 'longtemps', 'tip' => 'Tapé.']));

        $crawler = new Crawler((string) $this->client->getResponse()->getContent(), 'http://localhost');
        self::assertSame('Tapé.', $crawler->filter('[name="cms_page_fields[tip]"]')->attr('value'));
        self::assertFalse($this->fields()->of(CatalogueItemType::Content, (int) $content->getId(), $this->locale())->isFilled());
    }

    public function testStartingFromTheModelFillsTheEmptyFieldsOnly(): void
    {
        $content = $this->content();
        $model = $this->getService(CmsPageWriter::class)->createModel(self::TYPE, $this->locale(), 'Modèle');
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(ContentWriter::class)->saveContent($this->getService(PageContentTargets::class)->forPage($model, $this->locale()), Document::richText('<h2>Méthode</h2>'));
        $this->getService(CmsPageWriter::class)->saveFields($model, $this->locale(), ['duration' => 20, 'tip' => 'Du modèle.']);
        $this->fill($content, ['tip' => 'Le mien.']);

        self::assertSame(302, $this->submit($this->screen($this->url($content))->filter('[data-testid="cms-content-model-form"]')));

        self::assertSame(['duration' => 20, 'tip' => 'Le mien.'], $this->fields()->of(CatalogueItemType::Content, (int) $content->getId(), $this->locale())->draft);
    }

    public function testABriefFillsInTheFieldsInTheDraft(): void
    {
        $content = $this->contentWith('Avant');
        $this->publish($content);
        $this->api->answer(FakeAiGateway::response(json_encode(['version' => 1, 'sections' => [
            ['id' => 'faq', 'component' => 'cms:richtext', 'props' => ['html' => '<h2>Questions</h2>']],
        ], 'fields' => '{"duration":45,"tip":"Ventiler."}'], \JSON_THROW_ON_ERROR)));
        $form = $this->screen($this->url($content))->filter('[name="cms_brief[text]"]')->closest('form')?->form();
        self::assertNotNull($form);
        $form['cms_brief[text]'] = 'Les questions fréquentes.';

        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(['duration' => 45, 'tip' => 'Ventiler.'], $this->fields()->of(CatalogueItemType::Content, (int) $content->getId(), $this->locale())->draft);
        self::assertSame([], $this->printed($content), 'The site waits for the publication.');
    }

    public function testAnotherTemplateKeepsTheValuesItAlsoDefinesAndNoneForgetsThem(): void
    {
        $types = $this->getService(PageTypeWriter::class);
        $types->add('fields-second');
        $types->applyTo('fields-second', PageTypeTargets::fromArray(['content']));
        $types->saveField('fields-second', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $content = $this->contentWith('Avant');
        $id = (int) $content->getId();
        $this->fill($content, ['duration' => '10', 'tip' => 'Ventiler.']);
        $this->publish($content);
        $purger = new DepthRecordingPurger();

        $this->templates($purger)->follow(CatalogueItemType::Content, $id, 'fields-second');

        self::assertSame(['Astuce'], array_column($this->printed($content), 'label'));
        self::assertSame(['tip' => 'Ventiler.'], $this->fields()->of(CatalogueItemType::Content, $id, $this->locale())->draft);
        self::assertContains('content-'.$id, $purger->purged, 'Its pages print other values.');
        self::assertStringContainsString('"No template" deletes them all', $this->screen($this->url($content))->filter('#cms-content-template-help')->text());

        $purger->purged = [];
        $this->templates($purger)->leave(CatalogueItemType::Content, $id);

        self::assertSame([], $this->printed($content));
        self::assertContains('content-'.$id, $purger->purged);
        self::assertCount(0, $this->screen($this->url($content))->filter(self::FORM));
        self::assertNotNull($this->publishedAt($content), 'The sections stay online.');
    }

    public function testThePageOpenedFromTheSignedLinkPrintsTheValuesOfTheDraft(): void
    {
        $content = $this->contentWith('Avant');
        $this->fill($content, ['tip' => 'En ligne.']);
        $this->publish($content);
        $this->fill($content, ['tip' => 'Pas encore.']);
        self::assertSame(['En ligne.'], array_column($this->printed($content), 'text'));

        $link = (string) $this->getService(ItemPreviewLink::class)->pageUrlFor(new CatalogueItem(CatalogueItemType::Content, (int) $content->getId(), $this->locale(), 'Contenu', null, null, null, 'https://shop.test/contenu.html'));
        parse_str((string) parse_url($link, \PHP_URL_QUERY), $query);

        self::assertSame(['Pas encore.'], array_column($this->printed($content, null, $query), 'text'));
    }

    public function testAPageAndAnItemWithTheSameValuesPrintTheSameRows(): void
    {
        $content = $this->contentWith('Avant');
        $this->fill($content, ['duration' => '75', 'tip' => 'Ventiler.']);
        $this->publish($content);
        $writer = $this->getService(CmsPageWriter::class);
        $page = SavedDraft::of($writer, (new CmsPage())->setPageType(self::TYPE)->setVisible(1), $this->locale(), new PageDraft('Page'));
        $writer->saveFields($page, $this->locale(), ['duration' => 75, 'tip' => 'Ventiler.']);
        $this->getService(ContentWriter::class)->saveContent($this->getService(PageContentTargets::class)->forPage($page, $this->locale()), Document::richText('<h2>Page</h2>'));
        $writer->publish($page, $this->locale());
        $published = $this->getService(PublishedPageRepository::class)->find($page, $this->locale());

        $rows = json_decode($this->renderWith('{{ cms_page_fields(page)|json_encode|raw }}', ['page' => $published]), true, 512, \JSON_THROW_ON_ERROR);

        self::assertCount(2, $rows);
        self::assertSame($rows, $this->printed($content));
    }

    public function testWhoMayOnlyReadTheContentSavesNoField(): void
    {
        $content = $this->content();
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::PAGE => [AccessManager::VIEW]]));
        $screen = $this->screen($this->url($content));

        self::assertCount(0, $screen->filter('[data-testid="cms-content-fields-save"]'));
        self::assertSame(403, $this->send('POST', $this->url($content).'/fields', ['_token' => $this->tokenOfTheScripts($screen), 'cms_page_fields' => ['duration' => '5']]));
        self::assertFalse($this->fields()->of(CatalogueItemType::Content, (int) $content->getId(), $this->locale())->isFilled());
    }

    /** @return iterable<string, array{string, int|null}> */
    public static function nothing(): iterable
    {
        yield 'an item with no template' => ['content', 900777];
        yield 'a type that carries no document' => ['brand', 1];
        yield 'no item' => ['content', null];
    }

    #[DataProvider('nothing')]
    public function testAnythingElsePrintsNoRow(string $type, ?int $id): void
    {
        self::assertSame('[]', $this->renderWith('{{ cms_item_fields(type, id)|json_encode|raw }}', ['type' => $type, 'id' => $id]));
    }

    private function require(string $code, string $label): void
    {
        $this->getService(PageTypeWriter::class)->saveField(self::TYPE, null, $this->locale(), ['code' => $code, 'kind' => 'integer', 'label' => $label, 'required' => true]);
    }

    /** The service that gives and takes off a template, with a shared cache that remembers what it is told to drop. */
    private function templates(CachePurgerInterface $purger): ItemTemplates
    {
        return new ItemTemplates(
            $this->getService(ItemTemplateRows::class),
            $this->getService(PageTypeRepository::class),
            $this->getService(PageContentRows::class),
            $this->getService(PageRows::class),
            $this->getService(PageFields::class),
            $this->getService(ActivityLog::class),
            new CachePurger([$purger], new NullLogger()),
        );
    }

    private function fields(): ItemFields
    {
        return $this->getService(ItemFields::class);
    }

    /** @param array<string, string> $values */
    private function fill(Content $content, array $values): int
    {
        $form = $this->screen($this->url($content))->filter(self::FORM)->form();

        foreach ($values as $code => $value) {
            $form['cms_page_fields['.$code.']'] = $value;
        }

        return $this->send('POST', $form->getUri(), $form->getPhpValues());
    }

    private function submit(Crawler $form): int
    {
        return $this->send('POST', $form->form()->getUri(), $form->form()->getPhpValues());
    }

    /**
     * What a theme reads, as rows.
     *
     * @param array<mixed> $query of the page being served
     *
     * @return list<array{code: string, label: string, value: mixed, text: string}>
     */
    private function printed(Content $content, ?string $locale = null, array $query = []): array
    {
        $requests = $this->getService(RequestStack::class);
        $request = new Request($query);
        // The main request is the first of the stack.
        $held = [];

        while (null !== $current = $requests->pop()) {
            $held[] = $current;
        }

        $requests->push($request);

        try {
            return json_decode($this->renderWith('{{ cms_item_fields("content", id, locale)|json_encode|raw }}', ['id' => $content->getId(), 'locale' => $locale ?? $this->locale()]), true, 512, \JSON_THROW_ON_ERROR);
        } finally {
            $requests->pop();

            foreach (array_reverse($held) as $current) {
                $requests->push($current);
            }
        }
    }

    private function render(string $template, Content $content): string
    {
        return $this->renderWith($template, ['id' => $content->getId()]);
    }

    /** @param array<string, mixed> $context */
    private function renderWith(string $template, array $context): string
    {
        return $this->getService(Environment::class)->createTemplate($template)->render($context);
    }

    private function content(): Content
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $content = $factory->content($factory->folder(), ['title' => 'Notre méthode', 'locale' => $this->locale()]);
        $this->getService(ItemTemplates::class)->follow(CatalogueItemType::Content, (int) $content->getId(), self::TYPE);

        return $content;
    }

    private function contentWith(string $title): Content
    {
        $content = $this->content();
        $this->save($content, $title);

        return $content;
    }

    private function save(Content $content, string $title, ?string $locale = null): void
    {
        // A section rendered before any screen leaves the `app` global of Twig without a request.
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(ContentWriter::class)->saveContent($this->target($content, $locale), Document::richText('<h2>'.$title.'</h2>'));
    }

    private function publish(Content $content, ?string $locale = null): void
    {
        $this->getService(ContentWriter::class)->publish($this->target($content, $locale));
    }

    private function target(Content $content, ?string $locale = null): ContentTarget
    {
        return $this->itemTarget(CatalogueItemType::Content, (int) $content->getId(), $locale ?? $this->locale());
    }

    private function url(Content $content): string
    {
        return \sprintf('/admin/cms/catalogue/content/%d/content', $content->getId());
    }

    private function publishedAt(Content $content): ?\DateTimeInterface
    {
        return CmsItemContentQuery::create()->filterByItemType('content')->filterByItemId($content->getId())->filterByLocale($this->locale())->findOne()?->getPublishedAt();
    }
}
