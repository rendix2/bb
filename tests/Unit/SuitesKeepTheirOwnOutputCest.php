<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * Every run and suite has its own output directory. All shared tests/_output and `codecept clean` emptied it, so one run lost the
 * reports of the others, the Infection reports of the parts included (2026-12-22, web-project 0fe5428 / 2d8372d).
 */
class SuitesKeepTheirOwnOutputCest
{
    public function noTargetEmptiesTheOutput(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');

        $I->assertSame([], Strings::matchAll($makefile, '~^\t.*codecept clean.*$~m'));
    }

    public function everyRunOfSuiteNamesItsOutput(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');
        $runs = Strings::matchAll($makefile, '~^\t.*vendor/bin/codecept run.*$~m');
        $shared = [];

        foreach ($runs as $run) {
            if (!str_contains($run[0], '$(call suite-output,')) {
                $shared[] = Strings::trim($run[0]);
            }
        }

        $I->assertNotSame([], $runs);
        $I->assertSame([], $shared);
    }
}
