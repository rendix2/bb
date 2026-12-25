<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Facade\AccountDeletionFacade;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: deleting an account removed the mails and attempts of another account that uses today an address the deleted one had before.
 * Cause: the traces were deleted by the whole history of the e-mails of the account.
 * Fix: an address that is the current e-mail of another account is left out.
 * Found: 2026-12-25, review of the commits
 * Fails without the fix: yes, the mail of the other account is gone
 */
class DeletingAnAccountKeepsTheTracesOfAnAddressInUseCest
{
    public function theMailOfTheNewOwnerStays(RegressionTester $I) : void
    {
        $owner = $I->createUser('newowner');
        $deleted = $I->createUser('oldowner');

        $history = new UserEmailEntity(new DateTimeImmutable());
        $history->user = $deleted;
        $history->email = $owner->email;
        $deleted->addUserEmailEntity($history);
        $I->em()->persist($history);

        $mail = new MailEntity(new DateTimeImmutable());
        $mail->emailTo = $owner->email;
        $mail->subject = 'Subject';
        $mail->body = 'Body';
        $I->em()->persist($mail);
        $I->em()->flush();

        $I->grabService(AccountDeletionFacade::class)->delete($deleted);

        $I->em()->clear();
        $count = $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $owner->email]);
        $I->assertSame(1, $count, 'The mail of the other account was deleted.');

        foreach ($I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $owner->email]) as $row) {
            $I->em()->remove($row);
        }

        $I->em()->flush();
    }
}
