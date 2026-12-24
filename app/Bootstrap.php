<?php declare(strict_types=1);

namespace App;

use Contributte\Console\Application as ConsoleApplication;
use Nette\Application\Application as WebApplication;
use Nette\Bootstrap\Configurator;
use Nette\Utils\FileSystem;
use Tracy\Debugger;

final readonly class Bootstrap
{
    /** `1` turns the debug mode on. Only the development container sets it (docker-compose.yml). */
    public const string DEBUG_VARIABLE = 'NETTE_DEBUG';

    /** `1` switches to the database of the tests. Only the service bb-web-test and `make test-database` set it. */
    public const string TEST_DATABASE_VARIABLE = 'APP_TEST_DB';

    /** Written at build time by .docker/web/prod.Dockerfile, exists only inside the production image. */
    public const string PRODUCTION_MARKER = '/.docker-production-build';

    /**
     * Never shown nor logged by Tracy under these names, also a parameter of a URL (exact names only). The first names are the list common
     * to the projects, after the empty line those of this application.
     */
    public const array HIDDEN_KEYS = [
        'password',
        'pass',
        'key',
        'forgetKey',
        'apiKey',
        'apiToken',
        'token',
        'secret',
        'x-api-token',
        // the same header as PHP names it in $_SERVER, which the report of an exception lists
        'http_x_api_token',
        'authcode',
        'PHPSESSID',
        'passwordFingerprint',

        // bb: the fields of the password forms, the activation link and the cookie of the automatic login
        'password2',
        'currentPassword',
        'activationKey',
        'autoLogin',
    ];

    public function __construct(private string $productionMarker = self::PRODUCTION_MARKER)
    {
    }

    /**
     * The test database (config/env/testDatabase.neon) instead of the dev one, never in the production image. By a variable of the
     * environment only, never by anything a visitor sends (web-project also asks the Host header).
     */
    public function isTestDatabase() : bool
    {
        return !file_exists($this->productionMarker) && getenv(self::TEST_DATABASE_VARIABLE) === '1';
    }

    /**
     * Debug mode (Tracy with the source code) only where the environment asks for it: everywhere else it is off, whoever the visitor
     * is. Not by the IP address: behind the port mapping of Docker it says nothing.
     */
    public function isDebugMode() : bool
    {
        return getenv(self::DEBUG_VARIABLE) === '1';
    }

    public function boot(string $context) : Configurator
    {
        $sep = DIRECTORY_SEPARATOR;
        $dir = __DIR__;

        $projectDir = dirname($dir);
        $rootDir = $projectDir . $sep;

        $appDir = $rootDir . 'app';
        $binDir = $rootDir . 'bin';
        $configDir = $rootDir . 'config';
        $logDir = $rootDir . 'log';
        $logContextDir = $logDir . $sep . $context;
        $tempDir = $rootDir . 'temp';
        $wwwDir = $rootDir . 'www';

        $assetsDir = $wwwDir . $sep . 'assets';

        $databaseDir = $appDir . $sep . 'Database';
        $migrationsDir = $databaseDir . $sep . 'Migrations';
        $fixturesDir = $databaseDir . $sep . 'Fixtures';

        $modelDir = $appDir . $sep . 'Model';
        $entityDir = $modelDir . $sep . 'Entity';

        // its own temp (container, Doctrine metadata, mails): nothing read from one database is served for the other one
        $testDatabase = $this->isTestDatabase();
        $tempContextDir = $tempDir . $sep . $context . ($testDatabase ? '-test' : '');
        FileSystem::createDir($tempContextDir);
        $cacheDir = $tempContextDir . $sep . 'cache';
        $nettrineCacheDir = $cacheDir . $sep . 'nettrine';
        $mailDir = $tempContextDir . $sep . 'mails';

        $configurator = new Configurator();

        $configurator->addStaticParameters(
            [
                'binDir' => $binDir,
                'cacheDir' => $cacheDir,
                'configDir' => $configDir,
                'nettrineCacheDir' => $nettrineCacheDir,
                'migrationsDir' => $migrationsDir,
                'fixturesDir' => $fixturesDir,
                'rootDir' => $rootDir,
                'mailDir' => $mailDir,
                'logDir' => $logContextDir,
                'assetsDir' => $assetsDir,
                'entityDir' => $entityDir,
            ]
        );

        $configurator->setDebugMode($this->isDebugMode());

        $configurator->enableTracy($logContextDir);
        // here and not in a neon file: those are read when the container is made, and what fails before that is logged too
        // (Regression/Mail/SecretOfUrlStaysOutOfTheLogCest)
        array_push(Debugger::$keysToHide, ...self::HIDDEN_KEYS);
        array_push(Debugger::getBlueScreen()->keysToHide, ...self::HIDDEN_KEYS);
        // the arguments of a failed call go into the report of the exception, and with them the token of a link, the body of a mail or a
        // password (Regression/Mail/TokenOfFailedMailStaysOutOfTheLogCest). Tracy switches them on in enable(), so php.ini cannot do
        // this: it has to be said here, after it. A development container keeps them.
        if (!$configurator->isDebugMode()) {
            ini_set('zend.exception_ignore_args', '1');
        }

        $configurator->setTempDirectory($tempContextDir);

        $configurator->createRobotLoader()
            ->addDirectory($dir)
            ->register();

        $configurator->addConfig($configDir . $sep . 'common.neon');
        $configurator->addConfig($configDir . $sep . 'services.neon');

        // the environment is chosen by the debug mode only, never by what the client sends (the request URI chose env/test.neon until 2026-12-23)
        if ($configurator->isDebugMode()) {
            $configurator->addConfig($configDir . $sep . 'env' . $sep . 'dev.neon');
        } else {
            $configurator->addConfig($configDir . $sep . 'env' . $sep . 'prod.neon');
        }

        if ($testDatabase) {
            $configurator->addConfig($configDir . $sep . 'env' . $sep . 'testDatabase.neon');
        }

        return $configurator;
    }

    public function runWebApplication() : void
    {
        $this->boot('web')
            ->createContainer()
            ->getByType(WebApplication::class)
            ->run();
    }

    public function runConsoleApplication() : void
    {
        $this->boot('console')
            ->createContainer()
            ->getByType(ConsoleApplication::class)
            ->run();
    }
}
