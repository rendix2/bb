<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginAuthenticator;
use App\Core\AutoLoginService;
use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Application\Application;
use Nette\Http\IResponse;
use Nette\Security\AuthenticationException;
use Nette\Security\User;
use Tests\Support\Http\Response;
use Tests\Support\IntegrationTester;

/**
 * "Stay logged in": the tokens (only their hash is stored, an expired one is gone, a used one is replaced), the authenticator of
 * the cookie and AutoLoginService::tryLogin() - the hook of every request (Application::onPresenter, config/common.neon).
 */
class AutoLoginServicesCest
{
    public function aTokenIsStoredAsItsHashAndRotated(IntegrationTester $I) : void
    {
        $user = $I->createUser('intoken');
        $tokens = $I->grabService(AutoLoginTokenService::class);

        $token = $tokens->issue($user, '127.0.0.1', 'Local', 'Firefox');
        $entity = $tokens->find($token);

        $I->assertNotNull($entity);
        [$series, $secret] = explode(':', $token);
        $I->assertSame(hash('sha256', $series), $entity->seriesHash);
        $I->assertSame(hash('sha256', $secret), $entity->tokenHash);
        $I->assertSame(64, strlen($series));
        $I->assertSame(64, strlen($secret));

        $rotated = $tokens->rotate($entity, $token);
        $I->assertNotNull($rotated);
        $I->assertStringStartsWith($series . ':', $rotated);
        $I->assertNotSame($token, $rotated);
        $I->assertNotNull($tokens->find($rotated));
        // a moment after the replacement the old one still counts, and keeps what it has
        $I->assertNotNull($tokens->find($token));
        $I->assertNull($tokens->rotate($entity, $token));

        $tokens->revoke($rotated);
        $I->assertNull($tokens->find($rotated));
    }

    public function anExpiredTokenIsDeleted(IntegrationTester $I) : void
    {
        $user = $I->createUser('inexptoken');
        $tokens = $I->grabService(AutoLoginTokenService::class);

        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $entity = $tokens->find($token);
        $I->assertNotNull($entity);
        $entity->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->flush();

        $I->assertNull($tokens->find($token));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    public function theAuthenticatorLetsInOnlyAnActiveUserWithValidToken(IntegrationTester $I) : void
    {
        $user = $I->createUser('inauth', true, 'Normal');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $authenticator = $I->grabService(AutoLoginAuthenticator::class);

        $identity = $authenticator->authenticate($tokens->issue($user, '127.0.0.1', null, null), '');
        $I->assertSame($user->id, $identity->getId());
        $I->assertSame(['Normal'], $identity->getRoles());
        $I->assertSame($user->username, $identity->getData()['username']);
        $I->assertInstanceOf(DateTimeImmutable::class, $identity->getData()['user_last_login_time']);

        $I->expectThrowable(AuthenticationException::class, static fn () => $authenticator->authenticate('no-such-token', ''));

        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $user->isActive = false;
        $I->em()->flush();

        // the collection is loaded: deleting the rows alone would leave the deleted tokens in it
        $user = $I->reload(UserEntity::class, $user->id);
        $I->assertCount(2, $user->autoLogins);

        $I->expectThrowable(AuthenticationException::class, static fn () => $authenticator->authenticate($token, ''));
        $I->assertCount(0, $user->autoLogins);
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]), 'An inactive user kept his tokens.');
    }

    public function everyRequestLogsInByTheCookieAndOutTheDeactivatedUser(IntegrationTester $I) : void
    {
        $user = $I->createUser('intrylogin');
        $token = $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);

        // bb: the hook comes from the configuration, the container of the test has it too
        $hooks = $I->grabService(Application::class)->onPresenter;
        $I->assertContains([$I->grabService(AutoLoginService::class), 'tryLogin'], $hooks);

        $response = $this->response($I);

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, 'not-a-token');
        $I->amOnPage('/web.user.login/');
        $I->dontSee('Již jste přihlášeni.');
        $I->assertTrue($response->isCookieDeleted(AutoLoginAuthenticator::COOKIE_NAME), 'A cookie that does not work stayed.');

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token);
        $I->amOnPage('/web.user.login/');
        $I->see('Již jste přihlášeni.');

        // the used token is replaced: a new cookie for the whole lifetime, the old token is replaced
        $cookie = $response->sentCookie(AutoLoginAuthenticator::COOKIE_NAME);
        $I->assertNotNull($cookie, 'The used token was not replaced.');
        $I->assertSame(UserAutoLoginEntity::LIFETIME_DAYS . ' days', $cookie['time']);
        $tokens = $I->grabService(AutoLoginTokenService::class);
        // the old one still counts for the grace of a moment (AutoLoginTokenRule), it is not the one of the record any more
        $I->assertNotSame($token, $cookie['value']);
        $I->assertNotNull($tokens->find($cookie['value']));
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $cookie['value']);

        $user = $I->reload(UserEntity::class, $user->id);
        $user->isActive = false;
        $I->em()->flush();

        $I->amOnPage('/web.user.login/');
        $I->dontSee('Již jste přihlášeni.');
        $I->assertNull($I->grabService(User::class)->getIdentity(), 'The identity of a deactivated user stayed.');
        $I->assertTrue($response->isCookieDeleted(AutoLoginAuthenticator::COOKIE_NAME));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    public function theLoginFormSetsTheCookieAndTheLogoutDeletesIt(IntegrationTester $I) : void
    {
        $user = $I->createUser('inremember');
        $response = $this->response($I);

        // redirects are not followed: the next request would forget the cookies of this one
        $I->stopFollowingRedirects();
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => IntegrationTester::PASSWORD,
                'stayLoggedIn' => true,
            ],
        );

        $cookie = $response->sentCookie(AutoLoginAuthenticator::COOKIE_NAME);
        $I->assertNotNull($cookie, 'The login set no cookie.');
        // nothing of the protection of Nette's defaults (httpOnly, SameSite=Lax, secure by the configuration) is switched off
        $I->assertSame(
            [null, null, null, null, null],
            [$cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httpOnly'], $cookie['sameSite']],
        );
        $I->assertSame(UserAutoLoginEntity::LIFETIME_DAYS . ' days', $cookie['time']);
        $I->assertNotNull($I->grabService(AutoLoginTokenService::class)->find($cookie['value']));

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $cookie['value']);
        $I->amOnPage('/web.user.logout/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-logoutForm']), [], 'logout');

        $I->assertTrue($response->isCookieDeleted(AutoLoginAuthenticator::COOKIE_NAME), 'The logout left the cookie.');
        $I->assertNull($I->grabService(AutoLoginTokenService::class)->find($cookie['value']));
    }

    private function response(IntegrationTester $I) : Response
    {
        $response = $I->grabService(IResponse::class);
        $I->assertInstanceOf(Response::class, $response);

        return $response;
    }
}
