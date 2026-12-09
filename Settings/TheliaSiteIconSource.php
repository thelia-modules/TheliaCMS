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

namespace TheliaCMS\Settings;

use OpenStudio\CmsBundle\Settings\SiteIconSource;
use Thelia\Model\ConfigQuery;

/**
 * The icon of the site on Thelia: the file name the store form writes to `favicon_file`, in the `store`
 * folder of the image library of the shop.
 */
final readonly class TheliaSiteIconSource implements SiteIconSource
{
    /** Configuration key the store form writes the uploaded file name to. */
    private const string CONFIG_KEY = 'favicon_file';

    public function fileName(): ?string
    {
        $fileName = ConfigQuery::read(self::CONFIG_KEY);

        return \is_string($fileName) ? $fileName : null;
    }

    public function directory(): string
    {
        $configured = ConfigQuery::read('images_library_path');

        $base = \is_string($configured) && '' !== $configured
            ? THELIA_ROOT.$configured
            : THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'images';

        return $base.\DIRECTORY_SEPARATOR.'store';
    }
}
