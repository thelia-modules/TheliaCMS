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

namespace TheliaCMS\Tests\Integration;

use OpenStudio\CmsBundle\Zone\HeaderZone;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageQuery;

/**
 * The header zone as the model the writer takes: the storage hands back its row, the writer still carries a page.
 */
trait ReadsTheHeaderZone
{
    /**
     * The header zone, made when there is none, as the model the writer takes (the storage hands back its row).
     */
    protected function ensuredZone(): CmsPage
    {
        return CmsPageQuery::create()->findPk($this->getService(HeaderZone::class)->ensure()->id) ?? throw new \LogicException('The header zone was written and is gone.');
    }

    /**
     * The header zone when there is one, as the model.
     */
    protected function foundZone(): ?CmsPage
    {
        $zone = $this->getService(HeaderZone::class)->find();

        return null === $zone ? null : CmsPageQuery::create()->findPk($zone->id);
    }
}
