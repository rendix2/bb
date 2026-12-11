<?php declare(strict_types=1);

namespace Tests\Functional;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\FunctionalTester;

/**
 * A link from an e-mail with a user id that is not a number is no link of ours: a 404, never a 500 (PostgreSQL refused the
 * bigint and the Doctrine exception reached the visitor). Ported from web-project (2026-12-12).
 */
class LinkWithMalformedUserIdCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('linksProvider')]
    public function aUserIdThatIsNotANumberIsNotFound(FunctionalTester $I, Example $example) : void
    {
        $link = $example[0];
        assert(is_string($link));

        $I->amOnPage($link);
        $I->seeRefused(404, $link);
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
