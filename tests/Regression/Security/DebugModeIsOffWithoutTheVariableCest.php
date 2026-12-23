<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Bootstrap;
use Nette\Utils\Process;
use Tests\Support\RegressionTester;

/**
 * Symptom: any visitor got the Tracy page with the source code of the application (a 404 of an unknown address was enough).
 * Cause: `setDebugMode(true)` was written in Bootstrap after the detection by the IP address.
 * Fix: the debug mode is on only with the environment variable NETTE_DEBUG=1 (the development container), off otherwise.
 * Found: 2026-12-22, a 500 with the Tracy page for a removed address
 * Fails without the fix: the configurator of a process without the variable is in the debug mode.
 */
class DebugModeIsOffWithoutTheVariableCest
{
    public function foreignAddressWithoutTheVariableGetsNoDebugMode(RegressionTester $I) : void
    {
        $I->assertSame('off', $this->debugModeOfTheApplication(''));
        $I->assertSame('off', $this->debugModeOfTheApplication('0'));
    }

    public function theDevelopmentContainerHasItOn(RegressionTester $I) : void
    {
        $I->assertSame('on', $this->debugModeOfTheApplication('1'));
    }

    /**
     * In its own process, since the configurator switches Tracy of the whole process. The context console: booting the web one as the
     * developer creates temp/web/cache, which the web server cannot write to then.
     */
    private function debugModeOfTheApplication(string $variable) : string
    {
        $code = 'require "vendor/autoload.php"; $_SERVER["REMOTE_ADDR"] = "203.0.113.7";'
            . ' echo (new App\Bootstrap())->boot("console")->isDebugMode() ? "on" : "off";';

        $process = Process::runExecutable(
            PHP_BINARY,
            ['-r', $code],
            // never over the development database (TestsUseTheirOwnDatabaseCest)
            env: [
                Bootstrap::DEBUG_VARIABLE => $variable,
                'APP_TEST_DB' => '1',
            ] + getenv(),
            directory: dirname(__DIR__, 3),
        );

        return $process->getStdOutput();
    }
}
