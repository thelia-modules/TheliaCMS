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

namespace TheliaCMS\ImportExport;

use OpenStudio\CmsBundle\ImportExport\ExportingHost;
use Thelia\Model\ModuleQuery;

/**
 * A shop: its export carries the version of the module it runs.
 */
final readonly class TheliaExportingHost implements ExportingHost
{
    public function version(): string
    {
        return (string) (ModuleQuery::create()->findOneByCode('TheliaCMS')?->getVersion() ?? '');
    }
}
