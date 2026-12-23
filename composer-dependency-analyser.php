<?php declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

// `make deps` (composer-dependency-analyser): a used class of a package missing in composer.json, a package of require-dev used
// by the production code, a package nobody uses.
$configuration = (new Configuration())
    // the tests and the PHPStan extensions are development code: they may use require-dev
    ->addPathToScan(__DIR__ . '/tests', true)
    ->addPathToScan(__DIR__ . '/app/PHPStan', true)
    ->addPathToScan(__DIR__ . '/app/Database/Fixtures', true)
    ->addPathToScan(__DIR__ . '/bin', false)
    ->addPathToScan(__DIR__ . '/config', false)
    // the support classes of the tests (Tests\Support\...) are loaded by Codeception itself, not by the composer autoloader
    ->ignoreUnknownClassesRegex('~^Tests\\\\~')
    // a test may use what Codeception brings (phpunit, webdriver, psr/*, ...): the versions are Codeception's business
    ->ignoreErrorsOnPath(__DIR__ . '/tests', [ErrorType::SHADOW_DEPENDENCY])
    // the script of `make infection` is a development tool (it reads the JUnit XML of Codeception with DOM)
    ->ignoreErrorsOnPath(__DIR__ . '/bin/infection-junit.php', [ErrorType::SHADOW_DEPENDENCY])
    // the extensions of these packages are registered in config/*.neon (config/common.neon, config/ext/*.neon), no PHP code names
    // them, and the extensions / PHP extensions below are loaded by the runtime, not by a `use`
    ->ignoreErrorsOnPackages([
        'contributte/console-extra',
        'nette/assets',
        'nettrine/dbal',
        'nettrine/extensions-beberlei',
        'nettrine/migrations',
        'nettrine/orm',
        // bb: config/ext/redis.neon
        'contributte/redis',
    ], [ErrorType::UNUSED_DEPENDENCY])
    // the Doctrine caches are `Symfony\Component\Cache\Adapter\*` of config/ext/nettrine.neon: no PHP code of app/ names them, only a test
    ->ignoreErrorsOnPackages(['symfony/cache'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // bb: nothing uses these two (the layout of the forum loads the script of reCAPTCHA itself); whether they are removed is
    // the decision of the user, until then they stay in composer.json
    ->ignoreErrorsOnPackages(['nextras/secured-links', 'uestla/recaptcha-control'], [ErrorType::UNUSED_DEPENDENCY])
    // bb: the FileMailer of contributte/mail is the mailer of the development (config/env/dev.neon) and of the tests, mbstring is
    // used by the tests and at runtime by the libraries
    ->ignoreErrorsOnPackage('contributte/mail', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnExtension('ext-mbstring', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnExtensions([
        'ext-fileinfo',
        'ext-pdo_pgsql',
        'ext-session',
    ], [ErrorType::UNUSED_DEPENDENCY])

    // used directly, required by composer.json only through the packages of nettrine / contributte / nette, which set the
    // versions (the lower bounds of composer.json are aligned with alfred and family-tree, so they are not repeated here)
    ->ignoreErrorsOnPackages([
        'codeception/codeception',
        'doctrine/collections',
        'doctrine/data-fixtures',
        'doctrine/dbal',
        'doctrine/migrations',
        'doctrine/orm',
        'doctrine/persistence',
        'guzzlehttp/guzzle',
        'nette/php-generator',
        'symfony/console',
        'symfony/translation-contracts',
    ], [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnExtension('ext-filter', [ErrorType::SHADOW_DEPENDENCY])
    // RobotLoader is started by Nette\Bootstrap\Configurator (config, not a `use`), nettrine/fixtures is the console command
    // `doctrine:fixtures:load` that `make db` runs: both stay in `require` (a decision of the project, not of the analyser)
    ->ignoreErrorsOnPackages([
        'nette/robot-loader',
        'nettrine/fixtures',
    ], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);

// generated / git-ignored directories exist only after a test run or `codecept build`; a clean checkout (CI) has neither
$generated = [
    __DIR__ . '/tests/_output',
    __DIR__ . '/tests/Support/_generated',
];

foreach ($generated as $directory) {
    if (is_dir($directory)) {
        $configuration->addPathToExclude($directory);
    }
}

return $configuration;
