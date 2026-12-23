<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\Support\UnitTester;

/**
 * No test works over the development database: the test database is chosen by APP_TEST_DB=1 (never in the production image),
 * every suite with a container loads config/env/testDatabase.neon last and no suite asks the web server of the development.
 */
class TestsUseTheirOwnDatabaseCest
{
    private string|false $previous;

    public function _before() : void
    {
        $this->previous = getenv(Bootstrap::TEST_DATABASE_VARIABLE);
    }

    public function _after() : void
    {
        $this->set($this->previous);
    }

    public function theVariableChoosesTheTestDatabaseOutsideProduction(UnitTester $I) : void
    {
        $noMarker = __DIR__ . '/no-such-marker';

        $this->set('1');
        $I->assertTrue(new Bootstrap($noMarker)->isTestDatabase());
        $I->assertFalse(new Bootstrap(__FILE__)->isTestDatabase());

        $this->set(false);
        $I->assertFalse(new Bootstrap($noMarker)->isTestDatabase());
    }

    public function everySuiteUsesTheTestDatabaseAndTheTestServer(UnitTester $I) : void
    {
        $checked = 0;

        foreach (Finder::findFiles('*.suite.yml')->in(dirname(__DIR__)) as $file) {
            $suite = FileSystem::read($file->getPathname());
            $containers = substr_count($suite, 'configFiles:');
            $databases = preg_match_all('~codeception/local\.neon\n\s+- \.\./\.\./config/env/testDatabase\.neon\n~', $suite);

            $I->assertSame($containers, $databases, $file->getBasename());
            $I->assertStringNotContainsString('url: http://bb-web\n', $suite, $file->getBasename());
            $checked += $containers;
        }

        $I->assertGreaterThan(0, $checked);
    }

    public function theNameOfTheTestDatabaseEndsWithTest(UnitTester $I) : void
    {
        $neon = FileSystem::read(dirname(__DIR__, 2) . '/config/env/testDatabase.neon');

        $I->assertStringContainsString('database: "bb_test"', $neon);
        $I->assertStringContainsString('dbname=bb_test"', $neon);
    }

    private function set(string|false $value) : void
    {
        putenv(Bootstrap::TEST_DATABASE_VARIABLE . ($value === false ? '' : '=' . $value));
    }
}
