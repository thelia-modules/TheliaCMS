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

namespace TheliaCMS\Tests\Integration\Theme;

use Symfony\Component\Filesystem\Filesystem;
use Thelia\Model\ConfigQuery;

/**
 * Front themes written under `templates/frontOffice/` of the host for the
 * length of a test, and the shop pointed at one of them.
 *
 * The host sets its front theme by the variable `ACTIVE_FRONT_TEMPLATE`,
 * which wins over the `config` row: a row written by a test changes nothing.
 * The tearDown() of the test case calls forgetWrittenThemes().
 */
trait WritesFrontThemes
{
    /** The host sets the front theme by this variable. */
    private const string ACTIVE_THEME_VARIABLE = 'ACTIVE_FRONT_TEMPLATE';

    /** @var list<string> */
    private array $writtenThemes = [];

    private ?string $themeOfTheEnvironment = null;

    private bool $themeOfTheEnvironmentKept = false;

    /**
     * @param array<string, string> $files the files of the theme, by path relative to its folder
     *
     * @return string the absolute path of the folder
     */
    private function writeTheme(string $name, ?string $parent, array $files): string
    {
        $directory = THELIA_TEMPLATE_DIR.'frontOffice/'.$name;
        $filesystem = new Filesystem();
        $this->writtenThemes[] = $directory;

        $parentElement = null === $parent ? '' : '<parent>'.$parent.'</parent>';
        $filesystem->dumpFile($directory.'/template.xml', <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <template xmlns="http://thelia.net/schema/dic/template"
                    xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                    xsi:schemaLocation="http://thelia.net/schema/dic/template http://thelia.net/schema/dic/template/template-1_0.xsd">
                <descriptive locale="en"><title>{$name}</title></descriptive>
                {$parentElement}
                <languages><language>en_US</language></languages>
                <version>1.0.0</version>
                <stability>prod</stability>
            </template>
            XML);

        foreach ($files as $file => $content) {
            $filesystem->dumpFile($directory.'/'.$file, $content);
        }

        return $directory;
    }

    private function activateTheme(string $name): void
    {
        if (!$this->themeOfTheEnvironmentKept) {
            $this->themeOfTheEnvironment = $_ENV[self::ACTIVE_THEME_VARIABLE] ?? null;
            $this->themeOfTheEnvironmentKept = true;
        }

        $_ENV[self::ACTIVE_THEME_VARIABLE] = $name;
        ConfigQuery::resetCache();
    }

    private function forgetWrittenThemes(): void
    {
        (new Filesystem())->remove($this->writtenThemes);
        $this->writtenThemes = [];

        if ($this->themeOfTheEnvironmentKept) {
            if (null === $this->themeOfTheEnvironment) {
                unset($_ENV[self::ACTIVE_THEME_VARIABLE]);
            } else {
                $_ENV[self::ACTIVE_THEME_VARIABLE] = $this->themeOfTheEnvironment;
            }

            $this->themeOfTheEnvironmentKept = false;
        }

        ConfigQuery::resetCache();
    }
}
