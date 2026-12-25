<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\ActivationResult;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Facade\UserFacade;
use App\Model\Service\PasswordResetException;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: whoever read the database (a backup, a dump) could activate an account or take it over by a new password: the keys of
 * the links were stored as they are.
 * Cause: the tables kept the key of the mail, not its hash.
 * Fix: only the SHA-256 of a key is stored.
 * Found: 2026-12-25
 * Fails without the fix: the stored value opens the link.
 */
class TheStoredKeyOfLinkDoesNotWorkCest
{
    public function theStoredActivationKeyActivatesNothing(RegressionTester $I) : void
    {
        $user = $I->createUser('storedactivation', false);
        $activation = new UserActivationEntity(new \DateTimeImmutable('-1 minute'));
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', 'old-' . $user->username);
        $I->em()->persist($activation);
        $I->em()->flush();
        $I->grabService(UserFacade::class)->resendActivation($user->email);
        $I->em()->clear();
        $stored = $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($stored);

        $I->assertSame(
            ActivationResult::InvalidLink,
            $I->grabService(UserFacade::class)->activate((string) $user->id, $stored->activationKeyHash, RegressionTester::PASSWORD),
        );
    }

    public function theStoredResetKeyOpensNothing(RegressionTester $I) : void
    {
        $user = $I->createUser('storedreset');
        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);
        $I->em()->clear();
        $stored = $I->em()->getRepository(UserPasswordRequestEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($stored);

        $I->expectThrowable(
            PasswordResetException::class,
            fn () => $I->grabService(PasswordResetFacade::class)->requestOfLink((string) $user->id, $stored->forgetKeyHash),
        );
    }
}
