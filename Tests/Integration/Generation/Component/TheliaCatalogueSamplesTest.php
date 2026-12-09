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

namespace TheliaCMS\Tests\Integration\Generation\Component;

use OpenStudio\CmsBundle\Content\PickedRecord;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Tests\Contract\Generation\CatalogueSamplesContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Category;
use Thelia\Model\Folder;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\Product;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Generation\Component\TheliaCatalogueSamples;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The records of the shop the sample of a component may name, read from the catalogue of Thelia.
 */
final class TheliaCatalogueSamplesTest extends CmsIntegrationTestCase
{
    use CatalogueSamplesContract;

    protected function samples(): CatalogueSamples
    {
        return new TheliaCatalogueSamples();
    }

    protected function hostHasAShop(): bool
    {
        return true;
    }

    protected function givenRecords(PickedRecord $kind, string $olderTitle, string $newerTitle): array
    {
        [$first, $second] = $this->twoLocales();
        $older = $this->record($kind, '+1 day', true);
        $newer = $this->record($kind, '+2 days', true);
        $hidden = $this->record($kind, '+3 days', false);

        foreach ([[$older, $first, $olderTitle], [$older, $second, ''], [$newer, $first, ''], [$newer, $second, $newerTitle], [$hidden, $first, 'Caché'], [$hidden, $second, 'Hidden']] as [$model, $locale, $title]) {
            $model->setLocale($locale)->setTitle($title)->save();
        }

        return ['older' => (int) $older->getId(), 'newer' => (int) $newer->getId(), 'hidden' => (int) $hidden->getId()];
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }

    private function record(PickedRecord $kind, string $created, bool $visible): Product|Category|Folder
    {
        $fixtures = new FixtureFactory($this->getPropelConnection());
        $model = match ($kind) {
            PickedRecord::Product => $fixtures->product($fixtures->category(), $fixtures->taxRule(), $fixtures->currency(), ['ref' => 'SAMPLE-'.bin2hex(random_bytes(3))]),
            PickedRecord::Category => $fixtures->category(),
            PickedRecord::Folder => $fixtures->folder(),
            default => throw new \LogicException($kind->value.' is no record of the catalogue.'),
        };
        $model->setVisible($visible ? 1 : 0)->setCreatedAt(new \DateTime($created))->save();

        return $model;
    }
}
