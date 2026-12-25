<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use DateTimeImmutable;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * Symptom: the password of any account with a waiting reset request (anybody can ask for one with the e-mail) could be set
 *          without the secret of the link.
 * Cause: the secret was checked only in actionDefault(); a signal of the form sent to another action of the presenter skipped
 *        it, and the success handler took the account from the parameter userId alone.
 * Fix: PasswordResetFacade takes the id AND the secret and checks both, and the expiry, at every step; the form is created only
 *      on the action default.
 * Found: 2026-12-22, by the comparison with web-project
 * Fails without the fix: the first two tests find the password changed.
 */
class ResetNeedsTheSecretOfTheLinkCest
{
    private const string NewPassword = 'Attacker-Password-1234';

    public function aSignalToAnotherActionDoesNotResetThePassword(RegressionTester $I) : void
    {
        $this->sendForm($I, 'skip', '', '+1 day', false);
    }

    public function aWrongSecretDoesNotResetThePassword(RegressionTester $I) : void
    {
        $this->sendForm($I, 'skip', '&forgetKey=wrong', '+1 day', false);
    }

    public function anExpiredLinkDoesNotResetThePassword(RegressionTester $I) : void
    {
        $this->sendForm($I, 'default', '&forgetKey=the-secret', '-1 minute', false);
    }

    public function theLinkOfTheMailStillResetsThePassword(RegressionTester $I) : void
    {
        $this->sendForm($I, 'default', '&forgetKey=the-secret', '+1 day', true);
    }

    private function sendForm(RegressionTester $I, string $action, string $secret, string $validUntil, bool $changes) : void
    {
        $user = $I->createUser('Reset');
        $hashBefore = $user->password;

        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'the-secret');
        $request->validUntil = new \DateTimeImmutable($validUntil);
        $I->em()->persist($request);
        $I->em()->flush();
        $I->em()->clear();

        try {
            $I->sendAjaxPostRequest(
                '/web.user.forget-password.change/' . $action . '?userId=' . $user->id . $secret . '&do=changePasswordForm-submit',
                [
                    'password' => self::NewPassword,
                    'password2' => self::NewPassword,
                    'send' => 'send',
                ],
            );
        } catch (BadRequestException) {
            // refused with a 403 / 404: in the test process the exception comes out of the application
        }

        $after = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($after);
        assert($after instanceof UserEntity);
        $I->assertSame($changes, $after->password !== $hashBefore);
    }
}
