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
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * What the screens of the forms show of a form read from the storage: its title in the
 * language of the screen, its fields with their label, the one being edited.
 */
final class FormScreensTest extends AdminScreenTestCase
{
    use ReadsStoredForms;

    public function testTheListAndTheFormScreenShowTheTitleAndTheLabelsInTheLanguageOfTheScreen(): void
    {
        $writer = $this->getService(CmsFormWriter::class);
        $id = $writer->save(null, $this->locale(), new FormSettings(
            code: 'screens-form',
            active: true,
            recipients: '',
            storeSubmissions: true,
            retentionDays: 30,
            sendReceipt: false,
            privacyPolicyPageId: null,
            leadEvent: false,
            title: 'Screens title',
            description: '',
            submitLabel: '',
            successMessage: '',
            legalNotice: '',
            receiptSubject: '',
            receiptBody: '',
        ));
        $form = $this->storedForm($id);
        $first = $writer->saveField($form, null, $this->locale(), new FieldData(FieldType::Text, 'first', 'First label', true, '', '', '', 0));
        $writer->saveField($form, null, $this->locale(), new FieldData(FieldType::Email, 'second', 'Second label', false, '', '', '', 0));

        $list = $this->screen('/admin/cms/forms');
        self::assertStringContainsString('Screens title', $list->filter('[data-testid="cms-form-row-'.$id.'"]')->text());
        self::assertStringContainsString('screens-form', $list->filter('[data-testid="cms-form-row-'.$id.'"]')->text());

        $edit = $this->screen('/admin/cms/forms/'.$id.'/fields/'.$first);
        self::assertStringContainsString('Screens title', $edit->filter('body')->text());
        self::assertStringContainsString('First label', $edit->filter('[data-testid="cms-form-field-'.$first.'"]')->text());
        self::assertSame(2, $edit->filter('tr[data-testid^="cms-form-field-"]')->count());
        self::assertSame('First label', $edit->filter('input[name$="[label]"]')->attr('value'), 'The field being edited is filled with its label.');

        self::assertStringContainsString('Screens title', $this->screen('/admin/cms/forms/'.$id.'/submissions')->filter('h1, [data-testid="cms-submissions-heading"], .text-muted.fs-6')->text());
        self::assertStringContainsString('Screens title', $this->screen('/admin/cms/forms/'.$id.'/submissions/summary')->filter('h1, [data-testid="cms-submissions-heading"], .text-muted.fs-6')->text());
    }
}
