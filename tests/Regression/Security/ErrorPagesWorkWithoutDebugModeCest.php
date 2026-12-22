<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Application\IPresenterFactory;
use Tests\Support\RegressionTester;

/**
 * Symptom: without the debug mode an unknown address answered 500 instead of 404.
 * Cause: the errorPresenter `Error:Error4xx` means the class Error4xxPresenter, both classes were named ErrorPresenter; the debug
 * mode, which was always on, never used them.
 * Fix: Error4xxPresenter and Error5xxPresenter, as web-project.
 * Found: 2026-12-22, when the debug mode could be switched off for the first time
 * Fails without the fix: the presenter of the error page cannot be created.
 */
class ErrorPagesWorkWithoutDebugModeCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('errorPresenters')]
    public function theConfiguredErrorPresenterExists(RegressionTester $I, Example $example) : void
    {
        $name = $example[0];
        assert(is_string($name));

        $presenterFactory = $I->grabService(IPresenterFactory::class);

        $I->assertNotNull($presenterFactory->createPresenter($name));
    }

    /**
     * The names of `application.errorPresenter` in config/common.neon.
     *
     * @return list<array{string}>
     */
    protected function errorPresenters() : array
    {
        return [
            ['Error:Error4xx'],
            ['Error:Error5xx'],
        ];
    }
}
