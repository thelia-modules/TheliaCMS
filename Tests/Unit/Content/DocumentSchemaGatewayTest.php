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

namespace TheliaCMS\Tests\Unit\Content;

use OpenStudio\CmsBundle\Content\DocumentSchema;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Tests\Support\FakeSection;
use PHPUnit\Framework\TestCase;

/**
 * The strict schema against the validator of the gateway of Thelia: the two cases of `DocumentSchemaTest` of the
 * bundle that need a package of Thelia.
 */
final class DocumentSchemaGatewayTest extends TestCase
{
    private DocumentSchema $schema;

    protected function setUp(): void
    {
        $this->schema = new DocumentSchema(new SectionCatalog([new RichTextSection(), new FakeSection()]));
    }

    public function testTheHeaderOfAPageJoinsTheEnvelopeOnlyWhenAskedAndIsThenRequired(): void
    {
        $header = ['title', 'summary', 'description', 'og_title', 'og_description'];

        $without = $this->schema->strict(withFields: true, withSeo: true)['properties'];
        foreach ($header as $property) {
            self::assertArrayNotHasKey($property, $without, 'A page that is not translated is asked for the envelope it always was.');
        }

        $strict = $this->schema->strict(withFields: true, withSeo: true, withHeader: true);

        foreach ($header as $property) {
            self::assertSame('string', $strict['properties'][$property]['type']);
            self::assertContains($property, $strict['required'], 'Asked means required: a model held to a strict schema leaves an optional key out (seen on real translations, 2026-11-05).');
            self::assertStringContainsString('empty string', $strict['properties'][$property]['description'], 'The model is told how to say it has nothing to propose.');
        }

        $validator = new \Thelia\Domain\Ai\Guardrail\AiSchemaValidator();
        $empty = ['version' => 1, 'sections' => [], 'fields' => '{}', 'meta_title' => '', 'meta_description' => '', 'title' => '', 'summary' => '', 'description' => '', 'og_title' => '', 'og_description' => ''];
        self::assertSame([], $validator->validate($strict, $empty), 'An empty string says there is nothing to propose.');
        $withoutTitle = $empty;
        unset($withoutTitle['title']);
        self::assertNotSame([], $validator->validate($strict, $withoutTitle), 'An answer without the title asked for is refused.');

        self::assertArrayHasKey('meta_title', $strict['properties'], 'The search fields stay beside it.');
        self::assertStringContainsString('255', $strict['properties']['title']['description'], 'The model is told the limit it is held to.');
        self::assertSame([], $validator->validate($strict, ['title' => 'Nos tarifs', 'summary' => '<p>Court.</p>'] + $empty), 'The gateway of the core accepts the answer with a header.');
    }

    public function testTheGatewayOfTheCoreAcceptsADocumentAndRefusesAnUnknownKey(): void
    {
        $validator = new \Thelia\Domain\Ai\Guardrail\AiSchemaValidator();
        $strict = $this->schema->strict();
        $document = ['version' => 1, 'sections' => [['id' => 'intro', 'component' => RichTextSection::NAME, 'props' => '{}']]];

        self::assertSame([], $validator->validate($strict, $document), 'A document of the envelope passes the check the gateway runs on the answer.');
        self::assertNotSame([], $validator->validate($strict, $document + ['unknown' => true]), 'The envelope is closed: a key it does not name is refused.');
    }
}
