<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use Codeception\Util\Locator;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * Symptom: a signed in user could send confirmation mails about a change of the e-mail to any address without end.
 * Cause: the requests for a change of the e-mail had no limit, a right password clears the attempts of the password check.
 * Fix: 5 requests within 900 seconds per current e-mail and per IP address, counted apart from the requests for a new password.
 * Found: 2026-12-24, review of the user administration of web-project
 * Fails without the fix: yes, the sixth request is stored and mailed
 */
class EmailChangeRequestsAreLimitedCest
{
    private ?string $email;

    public function _before() : void
    {
        $this->email = null;
    }

    public function _after(RegressionTester $I) : void
    {
        // the attempts have no foreign key to the user, the address of the client is the same in every test
        foreach ($I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->findBy(['email' => $this->email]) as $attempt) {
            $I->em()->remove($attempt);
        }

        $I->em()->flush();
    }

    public function theSixthRequestIsNotSent(RegressionTester $I) : void
    {
        $user = $I->createUser('mailflood');
        $this->email = $user->email;
        $I->login($user->username, RegressionTester::PASSWORD);

        $addresses = [];

        for ($i = 1; $i <= 6; $i++) {
            $addresses[$i] = 'flood' . $i . '.' . Random::generate(10) . '@example.com';
            $I->amOnPage('/web.user.change-email/');
            $I->submitForm(
                Locator::find('form', ['id' => 'frm-changeEmailForm']),
                [
                    'currentPassword' => RegressionTester::PASSWORD,
                    'email' => $addresses[$i],
                ],
            );
        }

        $I->em()->clear();
        $I->assertSame(1, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $addresses[5]]), 'The fifth request is allowed.');
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $addresses[6]]), 'The sixth request was mailed.');
        $request = $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertSame($addresses[5], $request?->newEmail);
    }
}
