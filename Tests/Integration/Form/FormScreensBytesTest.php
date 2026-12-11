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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FieldData;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\FieldType;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsFormSubmission;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The HTML of the screens of the forms and their answers, of the skills and of the documentation, as `main` printed it
 * before they moved to the core (tokens, versions and ids normalised, only what the screens print themselves, the
 * rows of the records of the test only). Recorded with `RECORD_ADMIN_BYTES=1`, compared otherwise.
 */
final class FormScreensBytesTest extends AdminScreenTestCase
{
    use ReadsStoredForms;

    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    /** @var array{form: int, fields: list<int>, answers: list<int>} the ids of the records of the test, filled by fixtures() */
    private array $ids = ['form' => 0, 'fields' => [], 'answers' => []];

    public function testTheFormsListIsPrintedAsBefore(): void
    {
        $this->fixtures();

        $this->check('forms-list.html', $this->html('/admin/cms/forms'));
    }

    public function testTheFormEditScreenIsPrintedAsBefore(): void
    {
        $form = $this->fixtures();

        $this->check('forms-edit.html', $this->html('/admin/cms/forms/'.$form));
    }

    public function testTheNewFormScreenIsPrintedAsBefore(): void
    {
        $this->fixtures();

        $this->check('forms-new.html', $this->html('/admin/cms/forms/new'));
    }

    public function testTheFieldScreenIsPrintedAsBefore(): void
    {
        $form = $this->fixtures();
        $field = $this->ids['fields'][0];

        $this->check('forms-field.html', $this->html(\sprintf('/admin/cms/forms/%d/fields/%d', $form, $field)));
    }

    public function testTheAnswersListIsPrintedAsBefore(): void
    {
        $form = $this->fixtures();

        $this->check('forms-answers.html', $this->html(\sprintf('/admin/cms/forms/%d/submissions?from=2026-03-01&to=2026-03-03', $form)));
    }

    public function testTheSummaryIsPrintedAsBefore(): void
    {
        $form = $this->fixtures();

        $this->check('forms-summary.html', $this->html(\sprintf('/admin/cms/forms/%d/submissions/summary?from=2026-03-01&to=2026-03-03', $form)));
    }

    public function testTheSkillsListIsPrintedAsBefore(): void
    {
        $this->check('skills-list.html', $this->html('/admin/cms/skills'));
    }

    public function testTheSkillEditScreenIsPrintedAsBefore(): void
    {
        $this->check('skills-edit.html', $this->html('/admin/cms/skills/seo'));
    }

    public function testTheDocumentationIsPrintedAsBefore(): void
    {
        $this->check('documentation.html', $this->html('/admin/cms/documentation'));
    }

    private function fixtures(): int
    {
        $writer = $this->getService(CmsFormWriter::class);
        $id = $writer->save(null, $this->locale(), new FormSettings(
            code: 'bytes-contact',
            active: true,
            recipients: 'team@example.test',
            storeSubmissions: true,
            retentionDays: 30,
            sendReceipt: false,
            privacyPolicyPageId: null,
            leadEvent: false,
            title: 'Contact us',
            description: 'Write to us.',
            submitLabel: 'Send',
            successMessage: 'Thank you.',
            legalNotice: '',
            receiptSubject: '',
            receiptBody: '',
        ));
        $form = $this->storedForm($id);
        $first = $writer->saveField($form, null, $this->locale(), new FieldData(FieldType::Text, 'name', 'Your name', true, '', '', '', 0));
        $second = $writer->saveField($form, null, $this->locale(), new FieldData(FieldType::Email, 'email', 'Your email', false, '', '', '', 0));
        $this->ids = ['form' => $id, 'fields' => [$first, $second], 'answers' => []];

        foreach (['2026-03-01 10:00:00' => 'new', '2026-03-02 11:30:00' => 'handled'] as $at => $status) {
            $submission = (new CmsFormSubmission())
                ->setFormId($id)
                ->setLocale($this->locale())
                ->setEmail('ann@example.test')
                ->setData(json_encode([['name' => 'name', 'type' => 'text', 'label' => 'Your name', 'value' => 'Ann']], \JSON_THROW_ON_ERROR))
                ->setStatus($status)
                ->setCreatedAt($at);
            $submission->save();
            $this->ids['answers'][] = (int) $submission->getId();
        }

        return $id;
    }

    private function html(string $url): string
    {
        $this->screen($url);

        return $this->normalise((string) $this->client->getResponse()->getContent());
    }

    private function normalise(string $html): string
    {
        $html = (string) preg_replace('/(name="_token"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="_token")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="[a-z_]+\[_token\]"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="[a-z_]+\[_token\]")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="bo-token" content=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/\?v=[0-9a-f]{12}/', '?v=VERSION', $html);

        $form = $this->ids['form'];
        $html = (string) preg_replace('#(/forms/)'.$form.'\b#', '${1}FORM', $html);
        $html = (string) preg_replace('/(data-testid="cms-form-row-)'.$form.'"/', '${1}FORM"', $html);

        foreach ($this->ids['fields'] as $index => $id) {
            $html = (string) preg_replace('#(/fields/)'.$id.'\b#', '${1}FIELD'.($index + 1), $html);
            $html = (string) preg_replace('/(data-testid="cms-form-field-)'.$id.'"/', '${1}FIELD'.($index + 1).'"', $html);
        }

        foreach ($this->ids['answers'] as $index => $id) {
            $html = (string) preg_replace('#(/submissions/)'.$id.'\b#', '${1}ANSWER'.($index + 1), $html);
            $html = (string) preg_replace('/((?:data-testid|id)="cms-submission(?:-status)?-)'.$id.'("|-to-)/', '${1}ANSWER'.($index + 1).'${2}', $html);
            $html = (string) preg_replace('/(name="submissions\[\]" value=")'.$id.'"/', '${1}ANSWER'.($index + 1).'"', $html);
        }

        return self::owned($html);
    }

    /**
     * What the screens print themselves: the title, the opening of the body and the main part, with the rows of the
     * forms of the test only (a test earlier in the run may leave forms in the table).
     */
    private static function owned(string $html): string
    {
        $parts = [];

        foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
            if (1 === preg_match($pattern, $html, $found)) {
                $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
            }
        }

        return (string) preg_replace_callback(
            '#[ \t]*<tr data-testid="cms-form-row-(\w+)">.*?</tr>\n?#s',
            static fn (array $row): string => 'FORM' === $row[1] ? $row[0] : '',
            implode("\n", $parts),
        );
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            file_put_contents($file, $actual);
            self::markTestSkipped('recorded');
        }

        self::assertSame(self::withoutTheMarginOfTheLanguageSwitcher($this->withTheLocaleParameter((string) file_get_contents($file))), self::withoutTheMarginOfTheLanguageSwitcher($actual));
    }

    /**
     * The one difference the move to the core makes: the links name the language by its locale (`edit_locale=en_US`)
     * where `main` named it by its id (`edit_language_id=2`), except the links of the switcher of the back office, which
     * is its own component and names the language by id as before. The recording is read with the parameter renamed, so any
     * other byte that changed fails.
     */
    private function withTheLocaleParameter(string $recorded): string
    {
        $locale = static fn (string $id): string => (string) LangQuery::create()->findPk((int) $id)?->getLocale();
        $recorded = (string) preg_replace_callback('/name="edit_language_id" value="(\d+)"/', static fn (array $found): string => 'name="edit_locale" value="'.$locale($found[1]).'"', $recorded);

        return (string) preg_replace_callback('/edit_language_id=(\d+)(?!"\n\s+title="Edit information)/', static fn (array $found): string => 'edit_locale='.$locale($found[1]), $recorded);
    }
}
