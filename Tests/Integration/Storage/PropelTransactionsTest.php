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

namespace TheliaCMS\Tests\Integration\Storage;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Tests\Contract\Storage\TransactionsContract;
use Propel\Runtime\Connection\ConnectionManagerSingle;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\Document\PropelPageDocuments;
use TheliaCMS\Storage\PropelTransactionBoundary;

/**
 * The unit of work on Thelia: the Propel connection the core shares with the
 * tables of the shop (`rewriting_url`). Outside the transaction of the suite,
 * so that a commit is one: the pages and addresses of the test are removed at
 * the end.
 */
final class PropelTransactionsTest extends IntegrationTestCase
{
    use TransactionsContract;

    protected bool $useTransaction = false;

    /** @var list<int> */
    private array $pages = [];

    private ?Transactions $transactions = null;

    private ?\PDO $other = null;

    protected function tearDown(): void
    {
        if ([] !== $this->pages) {
            $this->addresses()->removeOfPages($this->pages);
            // The documents go with their page, by the key.
            CmsPageQuery::create()->filterById($this->pages)->delete();
        }

        $this->other = null;

        parent::tearDown();
    }

    protected function transactions(): Transactions
    {
        return $this->transactions ??= new Transactions(new PropelTransactionBoundary());
    }

    protected function documents(): PageDocuments
    {
        return new PropelPageDocuments();
    }

    protected function addresses(): PageAddresses
    {
        return $this->getService(TheliaPageAddresses::class);
    }

    protected function aPage(): int
    {
        $page = (new CmsPage())->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default');
        $page->save();

        return $this->pages[] = (int) $page->getId();
    }

    protected function seenFromAnotherConnection(int $documentId): bool
    {
        $statement = $this->otherConnection()->prepare('SELECT COUNT(*) FROM cms_page_document WHERE id = ?');
        $statement->execute([$documentId]);

        return 1 === (int) $statement->fetchColumn();
    }

    private function otherConnection(): \PDO
    {
        if (null !== $this->other) {
            return $this->other;
        }

        $manager = Propel::getServiceContainer()->getConnectionManager('TheliaMain');
        $configuration = $manager instanceof ConnectionManagerSingle ? $manager->getConfiguration() : [];

        if (!isset($configuration['dsn'])) {
            self::markTestSkipped('The connection of the suite was not built from a configuration a second one could reuse.');
        }

        return $this->other = new \PDO((string) $configuration['dsn'], $configuration['user'] ?? null, $configuration['password'] ?? null);
    }
}
