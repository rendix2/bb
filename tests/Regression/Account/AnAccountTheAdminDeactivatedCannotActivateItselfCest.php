<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\UserFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: an account that an administrator activated and later deactivated could activate itself again by the link of its
 * registration mail.
 * Cause: the activation stayed in the database after the decision of the administrator.
 * Fix: an account the administrator activated or deactivated has no waiting activation; a registration he left inactive keeps it.
 * Found: 2026-12-25
 * Fails without the fix: the activation of the deactivated account is still there.
 */
class AnAccountTheAdminDeactivatedCannotActivateItselfCest
{
    public function theActivationGoesWithTheDecision(RegressionTester $I) : void
    {
        $decided = $this->waiting($I, 'admindecided');
        $untouched = $this->waiting($I, 'adminleft');

        $this->save($I, $decided, true);
        $this->save($I, $decided, false);
        $this->save($I, $untouched, false);
        $I->em()->clear();

        $repository = $I->em()->getRepository(UserActivationEntity::class);
        $I->assertSame(0, $repository->count(['user' => $decided->id]));
        $I->assertSame(1, $repository->count(['user' => $untouched->id]));
    }

    private function waiting(RegressionTester $I, string $label) : UserEntity
    {
        $user = $I->createUser($label, false);
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', 'key-of-' . $user->username);
        $I->em()->persist($activation);
        $I->em()->flush();

        return $user;
    }

    private function save(RegressionTester $I, UserEntity $user, bool $isActive) : void
    {
        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->email = $user->email;
        $values->password = '';
        $values->isActive = $isActive;
        $I->grabService(UserFacade::class)->update($user->uuid->toString(), $values);
    }
}
