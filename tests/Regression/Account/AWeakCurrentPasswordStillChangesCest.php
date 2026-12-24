<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * Symptom: an account with a password that is short, weak or found in a breach could change neither its password nor its e-mail,
 *          the form complained about the CURRENT password.
 * Cause: the field of the current password was the control of a new password, with all its rules.
 * Fix: a plain password field (required, at most 512 characters) in both forms.
 * Found: 2026-12-24, review of the user administration of web-project
 * Fails without the fix: yes, the password stays and no change of the e-mail is requested
 */
class AWeakCurrentPasswordStillChangesCest
{
    private const string WEAK = 'weak';

    public function thePasswordIsChanged(RegressionTester $I) : void
    {
        $user = $this->loggedInWithWeakPassword($I);
        $new = 'Aa1!' . Random::generate(20);
        $I->amOnPage('/web.user.change-password/');

        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changePasswordForm']),
            [
                'currentPassword' => self::WEAK,
                'password' => $new,
                'password2' => $new,
            ],
        );

        $I->em()->clear();
        $stored = $I->em()->find(UserEntity::class, $user->id) ?? $I->fail('The user is gone.');
        $I->assertTrue($I->grabService(Passwords::class)->verify($new, $stored->password), 'The password was not changed.');
    }

    public function theChangeOfTheEmailIsRequested(RegressionTester $I) : void
    {
        $user = $this->loggedInWithWeakPassword($I);
        $I->amOnPage('/web.user.change-email/');

        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => self::WEAK,
                'email' => 'new-' . $user->email,
            ],
        );

        $I->assertSame(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
    }

    private function loggedInWithWeakPassword(RegressionTester $I) : UserEntity
    {
        $user = $I->createUser('weakpass');
        $user->password = $I->grabService(Passwords::class)->hash(self::WEAK);
        $I->em()->flush();
        $I->login($user->username, self::WEAK);

        return $user;
    }
}
