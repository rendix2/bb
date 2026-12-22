<?php declare(strict_types=1);

namespace Tests\Regression\Mail;

use App\Model\Entity\MailEntity;
use App\Model\Facade\UserFacade;
use App\Model\Service\UserEmailChangeService;
use App\UI\Web\User\Registration\RegistrationValues;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * A mail that was sent directly is kept in the table `mail` as sent, so that the queue does not send it again.
 *
 * Symptom: the queue (`mail:send-queue`, the scheduler) sent the mails of the registration, of the password reset and of the e-mail
 * change a second time, the one of the e-mail change with `[token]` instead of the link.
 * Cause: after `send()` the MailEntity of the log was saved with `sentAt` null, which means "waits in the queue".
 * Fix: `sentAt` is set where the mail is sent directly (UserFacade, UserEmailChangeService, ForgetPassword/Request).
 * Found: 2026-12-22, comparing bb with web-project.
 * Fails without the fix: the logged mail of the address waits in the queue (sentAt null).
 */
class DirectMailIsNotSentAgainByTheQueueCest
{
    public function registration(RegressionTester $I) : void
    {
        $tag = 'mailonce' . random_int(100000, 999999);

        $values = new RegistrationValues();
        $values->name = 'Mail';
        $values->surname = 'Once';
        $values->username = $tag;
        $values->email = $tag . '@example.com';
        $values->password = RegressionTester::PASSWORD;

        $I->grabService(UserFacade::class)->register($values);
        $I->em()->flush();

        $this->seeOnlySentMail($I, $values->email);
    }

    public function changeOfTheAddress(RegressionTester $I) : void
    {
        $user = $I->createUser('mailchange');
        $newEmail = 'new-' . $user->email;

        $I->grabService(UserEmailChangeService::class)->request($user, $newEmail);

        $this->seeOnlySentMail($I, $newEmail);
        $this->seeOnlySentMail($I, $user->email);
    }

    public function forgottenPassword(RegressionTester $I) : void
    {
        $user = $I->createUser('mailforgot');

        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);

        $this->seeOnlySentMail($I, $user->email);
    }

    private function seeOnlySentMail(RegressionTester $I, string $emailTo) : void
    {
        $repository = $I->em()->getRepository(MailEntity::class);

        $I->assertSame(1, $repository->count(['emailTo' => $emailTo]), 'The mail is not in the log.');
        $I->assertSame(
            0,
            $repository->count(
                [
                    'emailTo' => $emailTo,
                    'sentAt' => null,
                ],
            ),
            'The mail waits in the queue again.',
        );
    }
}
