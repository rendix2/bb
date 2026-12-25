<?php declare(strict_types=1);

namespace Tests\Regression\Mail;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: a password reset asked for with a forged `Host` header sent the victim a genuine mail whose link led to the attacker's
 * server, together with the secret of the link.
 * Cause: the absolute links of the mails ({link //...}) were built from the address of the request.
 * Fix: the mails use the address of the configuration (`env.url`), the application does not start without it.
 * Found: 2026-12-24
 * Fails without the fix: the link is built from the request (in the process of a test it has no host at all), not from `env.url`.
 * The test client cannot send a foreign host; checked against the test web server by hand with a forged header.
 */
class LinksOfMailsDoNotFollowTheHostHeaderCest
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

    public function theResetLinkHasTheAddressOfTheConfiguration(RegressionTester $I) : void
    {
        $user = $I->createUser('forgedhost');
        $this->email = $user->email;

        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);

        $I->em()->clear();
        $mail = $I->em()->getRepository(MailEntity::class)->findOneBy(['emailTo' => $user->email]) ?? $I->fail('No mail was sent.');
        $I->assertStringContainsString('href="http://bb-web-test/web.user.forget-password.change/', $mail->body);
    }
}
