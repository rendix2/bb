<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Model\Entity\RoleEntity;
use Tests\Support\RegressionTester;

/**
 * A removed role stops working at the next request.
 *
 * Symptom: a removed role Admin kept working until the session ended.
 * Cause: the roles in the session were those of the sign in.
 * Fix: `Core/SessionIdentityService` reads the CURRENT roles of the account at every request.
 * Found: 2026-12-24
 * Fails without the fix: the administration answers 200 after the role is removed instead of 403.
 */
class ARemovedRoleStopsWorkingCest
{
    public function aRemovedRoleStopsWorkingAtTheNextRequest(RegressionTester $I) : void
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        $user = $I->createUser('inrole', true, 'Admin');
        $I->login($user->username, RegressionTester::PASSWORD);
        $I->amOnPage('/admin.role.list/');
        $I->seeResponseCodeIs(200);

        $user->removeRoleEntity($role);
        $I->em()->flush();

        $I->seePageIsRefused('/admin.role.list/', 403);
    }
}
