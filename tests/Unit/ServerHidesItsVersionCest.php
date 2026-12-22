<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Tests\Support\UnitTester;

/**
 * The server does not tell what it runs and shows no PHP errors: the settings of the image (from web-project; bb has no production
 * image, so only the development one is checked).
 */
class ServerHidesItsVersionCest
{
    public function phpIsQuiet(UnitTester $I) : void
    {
        $ini = parse_ini_file(dirname(__DIR__, 2) . '/.docker/web/config/php.ini', false, INI_SCANNER_RAW);
        $I->assertIsArray($ini);

        $settings = ['expose_php', 'display_errors', 'display_startup_errors'];

        foreach ($settings as $setting) {
            $I->assertSame('Off', $ini[$setting] ?? null, $setting);
        }
    }

    public function theImageHidesTheVersionOfApache(UnitTester $I) : void
    {
        $content = FileSystem::read(dirname(__DIR__, 2) . '/.docker/web/Dockerfile');

        $I->assertStringContainsString('RUN a2enconf zz-hide-version', $content);
        $I->assertStringContainsString('COPY ./.docker/web/config/php.ini', $content);
    }
}
