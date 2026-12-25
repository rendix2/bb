<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * Symptom: a stolen session could try the current password without end, in the forms of the change of the password and of the e-mail.
 * Cause: the check of the current password was not limited.
 * Fix: 5 wrong passwords within 900 seconds block the account for both forms, a right one clears them (as in web-project).
 * Found: 2026-12-25, review of the commits
 * Fails without the fix: yes, the sixth try with the right password goes through
 */
class TheCurrentPasswordCannotBeGuessedCest
{
    private ?string $email;

    public function _before() : void
    {
        $this->email = null;
    }

    public function _after(RegressionTester $I) : void
    {
        foreach ($I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->findBy(['email' => $this->email]) as $attempt) {
            $I->em()->remove($attempt);
        }

        $I->em()->flush();
    }

    public function afterFiveWrongOnesTheRightOneIsRefusedInBothForms(RegressionTester $I) : void
    {
        $user = $I->createUser('guess');
        $this->email = $user->email;
        $I->login($user->username, RegressionTester::PASSWORD);

        for ($i = 0; $i < 5; $i++) {
            $this->changeEmail($I, 'wrong-' . $i, 'a.' . Random::generate(10) . '@example.com');
        }

        $this->changeEmail($I, RegressionTester::PASSWORD, 'b.' . Random::generate(10) . '@example.com');
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), 'The e-mail.');

        $new = 'Aa1!' . Random::generate(20);
        $I->amOnPage('/web.user.change-password/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changePasswordForm']),
            [
                'currentPassword' => RegressionTester::PASSWORD,
                'password' => $new,
                'password2' => $new,
            ],
        );

        $I->em()->clear();
        $stored = $I->em()->find(UserEntity::class, $user->id) ?? $I->fail('The user is gone.');
        $I->assertFalse($I->grabService(Passwords::class)->verify($new, $stored->password), 'The password was changed.');
    }

    private function changeEmail(RegressionTester $I, string $password, string $email) : void
    {
        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => $password,
                'email' => $email,
            ],
        );
    }
}
