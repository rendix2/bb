<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\RegressionTester;

/**
 * Symptom: one failed change of the e-mail address was written to the log twice.
 * Cause: the line with Debugger::log() was doubled.
 * Fix: one of the two lines removed.
 * Found: 2026-12-23, review of the commits
 * Fails without the fix: the presenter has the same log call twice in a row.
 */
class FailedEmailChangeIsLoggedOnceCest
{
    public function theExceptionIsLoggedOnce(RegressionTester $I) : void
    {
        $source = FileSystem::read(dirname(__DIR__, 3) . '/app/UI/Web/User/ChangeEmail/ChangeEmailPresenter.php');

        $I->assertNull(Strings::match($source, '~(Debugger::log\([^\n]+)\n\s*\1~'), 'The same log call twice in a row.');
    }
}
