<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Facade\UserFacade;
use App\UI\Web\User\Registration\RegistrationValues;
use Codeception\Util\Locator;
use Nette\Utils\Strings;
use Tests\Support\RegressionTester;

/**
 * The log of the sent mails (the table `mails`) must not hold a link that still works.
 *
 * Symptom: whoever could read the table found the link of a forgotten password (and set a new password of that account) or the
 * activation link of a new account.
 * Cause: the whole body of the mail, with the secret of the link, was saved; only the mail of the e-mail change masked it.
 * Fix: the secret is replaced by `[token]` in the saved copy (ForgetPassword/Request, UserFacade); the mail that is sent keeps it.
 * Found: 2026-12-24, when the presenters were moved to the clock.
 * Fails without the fix: the logged body contains the secret of the request / of the activation.
 */
class TheLoggedMailsKeepNoWorkingLinkCest
{
    public function theLinkOfForgottenPassword(RegressionTester $I) : void
    {
        $user = $I->createUser('maillink');

        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);

        $request = $I->em()->getRepository(UserPasswordRequestEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($request);
        $this->seeMasked($I, $user->email, $request->forgetKeyHash);
    }

    public function theActivationLink(RegressionTester $I) : void
    {
        $tag = 'maillink' . random_int(100000, 999999);

        $values = new RegistrationValues();
        $values->name = 'Mail';
        $values->surname = 'Link';
        $values->username = $tag;
        $values->email = $tag . '@example.com';
        $values->password = RegressionTester::PASSWORD;

        $I->grabService(UserFacade::class)->register($values);
        $I->em()->flush();

        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $activation = $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($activation);
        $this->seeMasked($I, $values->email, $activation->activationKeyHash);
    }

    private function seeMasked(RegressionTester $I, string $emailTo, string $hashOfKey) : void
    {
        $mail = $I->em()->getRepository(MailEntity::class)->findOneBy(['emailTo' => $emailTo]);
        $I->assertNotNull($mail, 'The mail is not in the log.');
        $I->trackCreatedEntity(MailEntity::class, $mail->id);

        // the key itself is nowhere stored: nothing in the body may be the one of the hash
        foreach (Strings::matchAll($mail->body, '~[0-9a-f]{64}~') as $match) {
            $I->assertNotSame($hashOfKey, hash('sha256', $match[0]), 'The log keeps a working link.');
        }

        $I->assertStringContainsString('[token]', $mail->body, 'The link is not in the logged body at all.');
    }
}
