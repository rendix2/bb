<?php declare(strict_types=1);

namespace Tests\Regression\Link;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: an activation or new password link with a userId that is not a number answered 500
 * Cause: the id went to the database as it came, PostgreSQL refused the bigint (ctype_digit() let a number beyond BIGINT through,
 *        found 2026-12-23)
 * Fix: the presenters answer 404 before any query
 * Found: 2026-12-12
 * Fails without the fix: the Doctrine exception comes out of the application instead of the 404
 */
class MalformedUserIdInLinkIsNotFoundCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('linksProvider')]
    public function aUserIdThatIsNotNumberIsNotFound(RegressionTester $I, Example $example) : void
    {
        $link = $example[0];
        assert(is_string($link));

        $I->seePageIsRefused($link, 404);
    }

    /**
     * The activation changes a state, so its link only shows a button: the malformed id arrives with the POST.
     */
    public function anActivationOfUserIdThatIsNotNumberIsRefused(RegressionTester $I) : void
    {
        foreach (['abc', '0', '99999999999999999999'] as $userId) {
            $I->amOnPage('/web.user.activation/?userId=' . $userId . '&key=none');
            $I->submitForm(Locator::find('form', ['id' => 'frm-activateForm']), ['password' => RegressionTester::PASSWORD], 'activate');
            $I->seeResponseCodeIs(200);
            $I->see('neplatný nebo vypršel');
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    protected function linksProvider() : array
    {
        return [
            'new password' => ['/web.user.forget-password.change/?userId=abc&forgetKey=none'],
            'new password, unknown number' => ['/web.user.forget-password.change/?userId=1&forgetKey=none'],
            'new password, a number beyond the column' => ['/web.user.forget-password.change/?userId=99999999999999999999&forgetKey=none'],
        ];
    }
}
