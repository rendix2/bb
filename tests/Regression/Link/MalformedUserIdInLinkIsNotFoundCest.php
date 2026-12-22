<?php declare(strict_types=1);

namespace Tests\Regression\Link;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\RegressionTester;

/**
 * Symptom: an activation or new password link with a userId that is not a number answered 500
 * Cause: the id went to the database as it came, PostgreSQL refused the bigint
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
    public function aUserIdThatIsNotANumberIsNotFound(RegressionTester $I, Example $example) : void
    {
        $link = $example[0];
        assert(is_string($link));

        $I->seePageIsRefused($link, 404);
    }

    /**
     * @return array<string, array{0: string}>
     */
    protected function linksProvider() : array
    {
        return [
            'activation' => ['/web.user.activation/?userId=abc&key=none'],
            'activation, unknown number' => ['/web.user.activation/?userId=1&key=none'],
            'new password' => ['/web.user.forget-password.change/?userId=abc&forgetKey=none'],
            'new password, unknown number' => ['/web.user.forget-password.change/?userId=1&forgetKey=none'],
        ];
    }
}
