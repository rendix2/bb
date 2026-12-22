<?php declare(strict_types=1);

namespace App;

use Contributte\Console\Application as ConsoleApplication;
use Nette\Application\Application as WebApplication;
use Nette\Bootstrap\Configurator;

final class Bootstrap
{
    /** `1` turns the debug mode on. Only the development container sets it (docker-compose.yml). */
    public const string DEBUG_VARIABLE = 'BB_DEBUG';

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

        $tempContextDir = $tempDir . $sep . $context;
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
        $configurator->setTempDirectory($tempContextDir);

        $configurator->createRobotLoader()
            ->addDirectory($dir)
            ->register();

        $configurator->addConfig($configDir . $sep . 'common.neon');
        $configurator->addConfig($configDir . $sep . 'services.neon');

        if ($configurator->isDebugMode()) {
            $configurator->addConfig($configDir . $sep . 'env' . $sep . 'dev.neon');
        } elseif (str_starts_with((string) filter_input(INPUT_SERVER, 'REQUEST_URI'), 'https://test.')) {
            $configurator->addConfig($configDir . $sep . 'env' . $sep . 'test.neon');
        } else {
            $configurator->addConfig($configDir . $sep . 'env' . $sep . 'prod.neon');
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
