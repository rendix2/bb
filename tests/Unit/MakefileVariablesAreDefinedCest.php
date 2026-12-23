<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * A recipe uses only variables the Makefile defines: an undefined one is silently empty (the targets rector and rector-fix were
 * copied from web-project with `$(PHP)`, which was not defined here).
 */
class MakefileVariablesAreDefinedCest
{
    /** built into make, or given on the command line (`make infection PART=...`) */
    private const array FromOutside = ['MAKE', 'CURDIR', 'RM', 'BASE', 'PART', 'KEEP', 'THREADS', 'FILTER'];

    public function everyUsedVariableIsDefined(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');
        $used = array_column(Strings::matchAll($makefile, '~(?<!\$)\$\(([A-Z_]+)\)~'), 1);
        $defined = array_column(Strings::matchAll($makefile, '~^([A-Z_]+)[ \t]*[:?]?=~m'), 1);

        $I->assertContains('PHP', $used);
        $I->assertSame([], array_values(array_unique(array_diff($used, $defined, self::FromOutside))));
    }
}
