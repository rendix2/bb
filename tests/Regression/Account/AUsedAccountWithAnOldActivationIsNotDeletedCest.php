<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Facade\CleanupFacade;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: an inactive account that had been used was deleted by `app:cleanup` when an old activation row was left with it
 * (activated by an administrator and deactivated later, before the decision removed the row; data of an older bb).
 * Cause: the expired activation alone said "never activated".
 * Fix: an account with any sign of use is neither cleaned up nor given a new activation link.
 * Found: 2026-12-25
 * Fails without the fix: the used accounts are deleted.
 */
class AUsedAccountWithAnOldActivationIsNotDeletedCest
{
    public function anySignOfUseKeepsTheAccount(RegressionTester $I) : void
    {
        $clean = $this->leftover($I, 'usedclean');
        $saved = $this->leftover($I, 'usedsaved');
        $saved->updatedAt = new DateTimeImmutable('-50 days');
        $remembered = $this->leftover($I, 'usedremember');
        $I->grabService(AutoLoginTokenService::class)->issue($remembered, '127.0.0.1', null, null);
        $withRole = $this->leftover($I, 'usedrole');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        $withRole->addRoleEntity($role);
        $changed = $this->leftover($I, 'usedpassword');

        foreach (['first', 'second'] as $hash) {
            $password = new UserPasswordEntity(new DateTimeImmutable('-55 days'));
            $password->user = $changed;
            $password->password = $hash;
            $I->em()->persist($password);
        }

        $I->em()->flush();
        $ids = [$clean->id, $saved->id, $remembered->id, $withRole->id, $changed->id];
        $I->em()->clear();

        $I->grabService(CleanupFacade::class)->cleanUp();
        $I->em()->clear();

        $kept = [];

        foreach ($ids as $id) {
            $kept[] = $I->em()->find(UserEntity::class, $id) !== null;
        }

        $I->assertSame([false, true, true, true, true], $kept);
    }

    private function leftover(RegressionTester $I, string $label) : UserEntity
    {
        $user = $I->createUser($label, false);
        $activation = new UserActivationEntity(new DateTimeImmutable('-60 days'));
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', 'key-of-' . $user->username);
        $I->em()->persist($activation);
        $I->em()->flush();

        return $user;
    }
}
