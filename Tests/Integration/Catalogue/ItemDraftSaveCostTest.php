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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\ProvenanceMark;
use Thelia\Domain\Ai\AiProvenance;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\BuildsItemTargets;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * What the save of the draft of an item costs, statement by statement, and the mark a generated draft keeps:
 * both are the same on every host and after every move of the editing layer.
 */
final class ItemDraftSaveCostTest extends CmsIntegrationTestCase
{
    use BuildsItemTargets;
    use CountsStatements;

    public function testTheSaveOfTheDraftOfAnItemSendsTheStatementsItSentBefore(): void
    {
        $writer = $this->getService(ContentWriter::class);
        // A save before the measure fills what the first render reads once per process (the catalogue of components).
        $writer->saveContent($this->itemTarget(CatalogueItemType::Product, $this->itemId('COST-W'), $this->locale()), Document::richText('<p>Chauffe.</p>'), null, 0);

        $id = $this->itemId('COST-A');
        $target = $this->itemTarget(CatalogueItemType::Product, $id, $this->locale());

        $first = $this->statementsSentBy(static fn () => $writer->saveContent($target, Document::richText('<p>Premier.</p>'), null, 0));
        $second = $this->statementsSentBy(static fn () => $writer->saveContent($target, Document::richText('<p>Second.</p>'), null, 1));

        $this->record('item first save', $first);
        $this->record('item second save', $second);

        self::assertSame(self::EXPECTED_FIRST, $this->shape($first));
        self::assertSame(self::EXPECTED_SECOND, $this->shape($second));
    }

    public function testTheMarkOfAGeneratedDraftIsStoredAsTheCoreWritesIt(): void
    {
        $mark = $this->mark(new AiProvenance('theliacms.page_generation', 'fake-model', new \DateTimeImmutable('2026-11-19T10:00:00+00:00'), 1));
        $id = $this->itemId('MARK-A');
        $writer = $this->getService(ContentWriter::class);
        $writer->saveContent($this->itemTarget(CatalogueItemType::Product, $id, $this->locale()), Document::richText('<p>Généré.</p>'), $mark, null);
        $page = $this->createPage('Marque stockée', published: false);
        $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<p>Généré.</p>'), $mark);

        $connection = $this->getPropelConnection();
        $item = $connection->query(\sprintf("SELECT draft_provenance FROM cms_item_content WHERE item_id = %d AND locale = '%s'", $id, $this->locale()))->fetchColumn();
        $stored = $connection->query(\sprintf("SELECT draft_provenance FROM cms_page_content WHERE page_id = %d AND locale = '%s'", $page->getId(), $this->locale()))->fetchColumn();

        $this->record('stored provenance of an item draft', [(string) $item]);
        $this->record('stored provenance of a page draft', [(string) $stored]);

        self::assertSame(self::EXPECTED_MARK, $item);
        self::assertSame(self::EXPECTED_MARK, $stored);
    }

    private function mark(AiProvenance $provenance): ?string
    {
        return ProvenanceMark::encode($provenance->toArray());
    }

    private function itemId(string $ref): int
    {
        $factory = new FixtureFactory($this->getPropelConnection());

        return (int) $factory->product($factory->category(), $factory->taxRule(), $factory->currency(), ['ref' => $ref.random_int(1000, 9999)])->getId();
    }

    /**
     * Each statement as its verb, its lock and its table: what is compared, not the values.
     *
     * @param list<string> $statements
     *
     * @return list<string>
     */
    private function shape(array $statements): array
    {
        return array_map(static function (string $sql): string {
            preg_match('/^(\w+)/', $sql, $verb);
            preg_match('/(?:FROM|INTO|UPDATE) `(\w+)`/', $sql, $table);

            return $verb[1].' '.($table[1] ?? '?').(str_contains($sql, 'FOR UPDATE') ? ' FOR UPDATE' : '');
        }, $statements);
    }

    /**
     * @param list<string> $statements
     */
    private function record(string $label, array $statements): void
    {
        $out = getenv('COUNTS_OUT');

        if (\is_string($out) && '' !== $out) {
            file_put_contents($out, \sprintf("== %s: %d\n%s\n", $label, \count($statements), implode("\n", $statements)), \FILE_APPEND);
        }
    }

    /** Recorded on main before the editing layer moved: `var/measure/counts-6c1a-main.out`. */
    private const array EXPECTED_FIRST = ['SELECT cms_item_content', 'SELECT cms_item_content', 'INSERT cms_item_content', 'INSERT admin_log'];
    private const array EXPECTED_SECOND = ['SELECT cms_item_content', 'SELECT cms_item_content FOR UPDATE', 'SELECT cms_item_content', 'UPDATE cms_item_content', 'INSERT admin_log'];
    private const string EXPECTED_MARK = '{"ai_generated":true,"usage":"theliacms.page_generation","model":"fake-model","generated_at":"2026-11-19T10:00:00+00:00","log_id":1}';
}
