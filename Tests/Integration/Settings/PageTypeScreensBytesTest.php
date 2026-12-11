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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The HTML of the page types screen (list, a type with fields, brief and model, a type without, a field being edited) as
 * `main` printed it before the screen moved to the core (tokens, versions and ids normalised, only what the screen prints
 * itself). Recorded with `RECORD_ADMIN_BYTES=1`, compared otherwise. Lot 6C3.
 */
final class PageTypeScreensBytesTest extends AdminScreenTestCase
{
    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    private const string FULL = 'bytes-recipe';

    private const string PLAIN = 'bytes-plain';

    private int $modelId = 0;

    public function testTheListIsPrintedAsBefore(): void
    {
        $this->givenTypes();

        $this->check('page-types-list.html', $this->html('/admin/cms/settings/page-types'));
    }

    public function testATypeWithFieldsBriefAndModelIsPrintedAsBefore(): void
    {
        $this->givenTypes();

        $this->check('page-types-edit-full.html', $this->html('/admin/cms/settings/page-types/'.self::FULL));
    }

    public function testATypeWithoutAnythingIsPrintedAsBefore(): void
    {
        $this->givenTypes();

        $this->check('page-types-edit-plain.html', $this->html('/admin/cms/settings/page-types/'.self::PLAIN));
    }

    public function testAFieldBeingEditedIsPrintedAsBefore(): void
    {
        $this->givenTypes();

        $this->check('page-types-field-edit.html', $this->html('/admin/cms/settings/page-types/'.self::FULL.'/fields/difficulty'));
    }

    private function givenTypes(): void
    {
        $locale = $this->locale();
        $writer = $this->getService(PageTypeWriter::class);
        $writer->add(self::FULL);
        $writer->add(self::PLAIN);
        $writer->describe(self::FULL, $locale, 'Bytes recipe', 'A recipe, step by step.', new Brief('A seasonal recipe.', 'warm', 'cooks'), instructions: "- 300 words at most.\n- Ingredients first.");
        $writer->saveField(self::FULL, null, $locale, ['code' => 'title_line', 'kind' => 'text', 'label' => 'Title line', 'translated' => true]);
        $writer->saveField(self::FULL, null, $locale, ['code' => 'difficulty', 'kind' => 'choice', 'label' => 'Difficulty', 'choices' => ['easy', 'hard'], 'required' => true]);
        $writer->saveField(self::FULL, null, $locale, ['code' => 'servings', 'kind' => 'integer', 'label' => 'Servings', 'min' => 1, 'max' => 12, 'unit' => 'people']);
        $this->modelId = $this->getService(CmsPageWriter::class)->createModel(self::FULL, $locale, 'Bytes recipe (model)');
    }

    private function html(string $url): string
    {
        $this->screen($url);

        return $this->normalise((string) $this->client->getResponse()->getContent());
    }

    private function normalise(string $html): string
    {
        $html = (string) preg_replace('/(name="[^"]*_token\]?"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="[^"]*_token\]?")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="bo-token" content=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/\?v=[0-9a-f]{12}/', '?v=VERSION', $html);
        $html = (string) preg_replace('#(/admin/cms/pages/)'.$this->modelId.'(?![0-9])#', '$1@MODEL@', $html);
        $html = (string) preg_replace('/(name="id" value=")'.$this->modelId.'"/', '$1@MODEL@"', $html);

        $parts = [];

        foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
            if (1 === preg_match($pattern, $html, $found)) {
                $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
            }
        }

        $html = implode("\n", $parts);

        // The types of the database before the run are not the fixtures' to print.
        $html = (string) preg_replace_callback(
            '#[ \t]*<tr data-testid="cms-page-type-row-([\w-]+)">.*?</tr>\n?#s',
            static fn (array $row): string => \in_array($row[1], [self::FULL, self::PLAIN], true) ? $row[0] : '',
            $html,
        );

        return $html;
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            file_put_contents($file, $actual);
            self::assertNotSame('', $actual, 'recorded');

            return;
        }

        self::assertSame(self::withoutTheMarginOfTheLanguageSwitcher((string) file_get_contents($file)), self::withoutTheMarginOfTheLanguageSwitcher($this->asBeforeTheLocale($actual)));
    }

    /**
     * The one difference the move to the core makes: links and form actions name the language by its locale
     * (`edit_locale=en_US`) where `main` named it by its id (`edit_language_id=2`); converted back before comparing.
     */
    private function asBeforeTheLocale(string $html): string
    {
        $ids = [];

        foreach (LangQuery::create()->find() as $lang) {
            $ids[(string) $lang->getLocale()] = (int) $lang->getId();
        }

        return (string) preg_replace_callback('/edit_locale=([A-Za-z_]+)/', static fn (array $found): string => 'edit_language_id='.($ids[$found[1]] ?? $found[1]), $html);
    }
}
