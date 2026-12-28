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

namespace TheliaCMS\Tests\Unit\Compat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The five classes the README of 2.43.1 documents answer to their old names, each file read only when its class is named
 * (the autoloader of the process is the only thing that reads it, hence one process per case: a class is aliased once).
 */
final class LegacyClassAliasesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function aliasedClasses(): iterable
    {
        yield 'ContentKind' => ['TheliaCMS\Content\Kind\ContentKind', 'OpenStudio\CmsBundle\Content\Kind\ContentKind', '3.0'];
        yield 'KindContents' => ['TheliaCMS\Page\Kind\KindContents', 'OpenStudio\CmsBundle\Page\Kind\KindContents', '3.0'];
        yield 'SubmissionCheckEvent' => ['TheliaCMS\Form\SubmissionCheckEvent', 'OpenStudio\CmsBundle\Form\SubmissionCheckEvent', '3.0'];
        yield 'PublishedPage' => ['TheliaCMS\Page\PublishedPage', 'OpenStudio\CmsBundle\Page\PublishedPage', '3.0'];
        yield 'PageImage' => ['TheliaCMS\Page\PageImage', 'OpenStudio\CmsBundle\Page\PageImage', '3.0'];
        yield 'SiteExporter' => ['TheliaCMS\ImportExport\SiteExporter', 'OpenStudio\CmsBundle\ImportExport\SiteExporter', '3.5'];
        yield 'SiteImporter' => ['TheliaCMS\ImportExport\SiteImporter', 'OpenStudio\CmsBundle\ImportExport\SiteImporter', '3.5'];
    }

    #[DataProvider('aliasedClasses')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheOldNameIsTheClassOfTheBundleAndNamingItReportsTheDeprecation(string $old, string $new, string $since): void
    {
        self::assertFalse(class_exists($old, false) || interface_exists($old, false), 'Nothing reads the file before the old name is asked for.');

        $this->expectUserDeprecationMessage(\sprintf('Since thelia/cms-module %s: The class "%s" is deprecated, use "%s" instead. The alias is removed in 4.0.', $since, $old, $new));

        self::assertTrue(class_exists($old) || interface_exists($old));
        self::assertSame($new, (new \ReflectionClass($old))->getName());
    }

    #[DataProvider('aliasedClasses')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAskingForTheNewNameLoadsNoAliasFile(string $old, string $new, string $since): void
    {
        self::assertTrue(class_exists($new) || interface_exists($new));
        self::assertFalse(class_exists($old, false) || interface_exists($old, false));
    }
}
