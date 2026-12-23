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

    public function theVisitorChoosesNothing(UnitTester $I) : void
    {
        $source = FileSystem::read(dirname(__DIR__, 2) . '/app/Bootstrap.php');

        $I->assertStringNotContainsString('HTTP_HOST', $source, 'A visitor sends the Host header: it must not choose the database.');
        $I->assertStringNotContainsString('REQUEST_URI', $source, 'A visitor sends the request URI: it must not choose the configuration.');
    }

    public function theNameOfTheTestDatabaseEndsWithTest(UnitTester $I) : void
    {
        $neon = FileSystem::read(dirname(__DIR__, 2) . '/config/env/testDatabase.neon');

        $I->assertStringContainsString('database: "bb_test"', $neon);
        $I->assertStringContainsString('dbname=bb_test"', $neon);
    }

    /**
     * A test that builds a container of its own must add testDatabase.neon too (alfred 2026-12-22: six did not and wrote into the
     * development database).
     */
    public function aTestThatBuildsItsOwnContainerAddsTheTestDatabase(UnitTester $I) : void
    {
        $tests = dirname(__DIR__);
        $builders = 0;

        foreach (Finder::findFiles('*.php')->from($tests)->exclude('_generated', '_output', 'Unit') as $file) {
            $source = FileSystem::read($file->getPathname());

            // `new Bootstrap()->boot()` builds the container of the application itself (which database: the variable APP_TEST_DB)
            if (!str_contains($source, 'new Configurator') && !str_contains($source, 'addConfig(') && !str_contains($source, '->boot(')) {
                continue;
            }

            $builders++;
            // the container of a suite (its `configFiles:`) already ends with the test database
            $I->assertTrue(
                str_contains($source, 'testDatabase.neon') || str_contains($source, "['configFiles']") || str_contains($source, 'APP_TEST_DB'),
                substr($file->getPathname(), strlen($tests) + 1),
            );
        }

        $I->assertGreaterThan(0, $builders, 'The scan found no test that builds a container: the guard would watch nothing.');
    }

    public function noWebServerBecomesAnotherEnvironmentByFile(UnitTester $I) : void
    {
        $files = ['.htaccess', 'www/.htaccess'];
        $checked = 0;

        foreach ($files as $file) {
            $path = dirname(__DIR__, 2) . '/' . $file;

            if (is_file($path)) {
                $I->assertStringNotContainsString('SetEnv', FileSystem::read($path), $file);
                $I->assertStringNotContainsString('APP_TEST_DB', FileSystem::read($path), $file);
                $checked++;
            }
        }

        $I->assertGreaterThan(0, $checked, 'No .htaccess was found: the guard would watch nothing.');
    }

    private function set(string|false $value) : void
    {
        putenv(Bootstrap::TEST_DATABASE_VARIABLE . ($value === false ? '' : '=' . $value));
    }
}
