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

// Deprecated alias kept until 4.0 (see TheliaCMS\Compat\Legacy2x). Read by the autoloader only when something names the old class,
// and excluded from the services of the module (TheliaCMS::configureServices()): it must declare no class or interface.
trigger_deprecation('thelia/cms-module', '3.5', 'The class "%s" is deprecated, use "%s" instead. The alias is removed in 4.0.', 'TheliaCMS\ImportExport\SiteImporter', 'OpenStudio\CmsBundle\ImportExport\SiteImporter');

class_alias('OpenStudio\CmsBundle\ImportExport\SiteImporter', 'TheliaCMS\ImportExport\SiteImporter');
