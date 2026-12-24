<?php declare(strict_types=1);

namespace Tests\Regression\Mail;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Process;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * The report of an exception holds no secret of a header of the request.
 *
 * Symptom: the token sent in the header X-Api-Token was in the report of an exception in log/.
 * Cause: the report lists $_SERVER, where the header is HTTP_X_API_TOKEN; only the name `x-api-token` was hidden.
 * Fix: `http_x_api_token` in `Bootstrap::HIDDEN_KEYS`.
 * Found: 2026-12-24.
 * Fails without the fix: the report has the token.
 */
class SecretOfHeaderStaysOutOfTheLogCest
{
    public function theTokenOfTheHeaderIsNotInTheReport(RegressionTester $I) : void
    {
        $root = dirname(__DIR__, 3);
        $directory = $root . '/temp/tracy-report-' . Random::generate(8);
        FileSystem::createDir($directory);
        $secret = Random::generate(64, '0-9a-f');
        // a free port: the one the system gives out to a socket that is closed again
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        assert($socket !== false);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $server = Process::runExecutable(
            PHP_BINARY,
            ['-S', $address, $root . '/tests/Support/Tracy/router-log-exception.php'],
            env: [
                'NETTE_DEBUG' => '0',
                'APP_TEST_DB' => '1',
                'REPORT_DIR' => $directory,
            ] + getenv(),
            directory: $root,
        );

        try {
            $context = stream_context_create(['http' => ['header' => 'X-Api-Token: ' . $secret]]);
            $answer = false;
            $deadline = microtime(true) + 20.0;

            while ($answer === false && microtime(true) < $deadline) {
                // refused until the server listens
                $answer = @file_get_contents('http://' . $address . '/', context: $context);

                if ($answer === false) {
                    usleep(50000);
                }
            }

            $I->assertIsString($answer, 'The server did not answer.');
            $reports = '';

            foreach (Finder::findFiles('exception--*')->in($directory) as $file) {
                $reports .= FileSystem::read($file->getPathname());
            }

            // the header is listed, otherwise the test watches nothing
            $I->assertStringContainsString('HTTP_X_API_TOKEN', $reports);
            $I->assertStringNotContainsString($secret, $reports);
        } finally {
            $server->terminate();
            FileSystem::delete($directory);
        }
    }
}
