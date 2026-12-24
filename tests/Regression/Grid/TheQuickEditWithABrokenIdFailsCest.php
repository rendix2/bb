<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * The quick edit of the list of the users with an id that is no uuid is a 404.
 *
 * Symptom: an error 500 (ValueNotConvertible) for a forged submit.
 * Cause: the builder of the inline form looked the account up by the `_id` of the request before anything checked it.
 * Fix: `Uuid::isValid()` in `onControlAdd` of `UserDataGrid` (as web-project); `SecuredDatagrid` answers 404 then.
 * Found: 2026-12-24, by GridSignalIdsCest taken over from web-project.
 * A submit whose other fields are invalid too still ends with a 500 (the grid redraws the row, `onSubmit` is not called): not covered.
 * Fails without the fix: ValueNotConvertible.
 */
class TheQuickEditWithABrokenIdFailsCest
{
    public function theSubmitIsNotFound(RegressionTester $I) : void
    {
        $I->loginAsAdmin();
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
        $code = null;

        try {
            $I->sendAjaxPostRequest(
                '/admin.user.list/?do=grid-filter-submit',
                [
                    'inline_edit' => [
                        '_id' => 'abc',
                        '_primary_where_column' => 'uuid',
                        'name' => 'Broken',
                        'surname' => 'Id',
                        'username' => 'brokenid',
                        'email' => 'brokenid@example.com',
                        'isActive' => '1',
                        'submit' => 'x',
                    ],
                ],
            );
        } catch (BadRequestException $exception) {
            $code = $exception->getHttpCode();
        }

        $I->assertSame(404, $code);
    }
}
