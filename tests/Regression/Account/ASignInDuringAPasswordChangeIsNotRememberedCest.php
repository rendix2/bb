<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Core\AutoLoginService;
use App\Core\IdentityFactory;
use App\Model\Entity\UserAutoLoginEntity;
use Codeception\Stub;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Security\Passwords;
use Nette\Security\User;
use Nette\Security\UserStorage;
use Tests\Support\RegressionTester;

/**
 * Symptom: a "stay logged in" sign in with the old password, running while the owner reset the password, stayed signed in for good.
 * Cause: the token was made after the check of the password, past the revocation of the reset, and nothing ties a token to a password.
 * Fix: the token is made under the lock of the row of the user and only when the password is still the one signed in with.
 * Found: 2026-12-25
 * Fails without the fix: the account has one "stay logged in" record.
 */
class ASignInDuringAPasswordChangeIsNotRememberedCest
{
    public function noTokenIsMade(RegressionTester $I) : void
    {
        $user = $I->createUser('signinduringreset');
        // the identity of the sign in, made with the old password
        $identity = $I->grabService(IdentityFactory::class)->create($user);
        // another request resets the password between the check of the old one and the token
        $user->password = $I->grabService(Passwords::class)->hash('Reset-by-the-owner-77x');
        $I->em()->flush();

        $storage = Stub::makeEmpty(UserStorage::class, ['getState' => [true, $identity, null]]);
        // getHttpRequest() / getUser() are final: the collaborators go in by injectPrimary()
        $presenter = new class extends Presenter {
        };
        $presenter->injectPrimary(
            Stub::makeEmpty(IRequest::class),
            Stub::makeEmpty(IResponse::class),
            null,
            null,
            $I->grabService(Session::class),
            new User($storage),
        );

        $I->grabService(AutoLoginService::class)->remember($presenter, $user, '127.0.0.1', null);

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }
}
