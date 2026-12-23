<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginAuthenticator;
use App\Core\AutoLoginTokenService;
use Nette\Http\IResponse;
use Tests\Support\Http\Response;
use Tests\Support\MutationTester;

/**
 * The administration is the one place that logs in by the "stay logged in" cookie itself (AdminBasePresenter::startup() calls
 * AutoLoginService::login() and answers 401 when it says no).
 *
 * Target: app/Core/AutoLoginService.php
 * Missed because: the cookie login was tested on a public page only, where what login() returns is not read
 * Found: 2026-12-23 by `make infection`
 */
class AdminCookieLoginCest
{
    private const string PAGE = '/admin.ban.list/';

    public function withoutWorkingCookieTheAdministrationAsksForTheLogin(MutationTester $I) : void
    {
        $I->seePageIsRefused(self::PAGE, 401);

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, 'not-a-token');
        $I->seePageIsRefused(self::PAGE, 401);
    }

    public function theCookieOfAdminOpensTheAdministration(MutationTester $I) : void
    {
        $admin = $I->createUser('mutadmin', role: 'Admin');
        $token = $I->grabService(AutoLoginTokenService::class)->issue($admin, '127.0.0.1', null, null);

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token);
        $I->amOnPage(self::PAGE);

        $I->seeResponseCodeIs(200);
    }

    public function somebodyLoggedInIsNotLoggedInAgainByTheCookie(MutationTester $I) : void
    {
        $user = $I->createUser('mutlogged');
        $I->login($user->username, MutationTester::PASSWORD);
        $token = $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token);

        $I->amOnPage('/web.user.login/');

        $response = $I->grabService(IResponse::class);
        $I->assertInstanceOf(Response::class, $response);
        assert($response instanceof Response);
        $I->assertNull($response->sentCookie(AutoLoginAuthenticator::COOKIE_NAME), 'The token was replaced although nobody logged in.');
    }
}
