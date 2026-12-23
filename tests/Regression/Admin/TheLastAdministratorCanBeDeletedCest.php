<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use App\Model\Entity\UserEntity;
use Tests\Support\RegressionTester;

/**
 * The last active administrator is not deleted from the list of the users.
 *
 * Symptom: the administrator deleted his own account (the only administrator) in the list of the users and nobody could administer the forum.
 * Cause: the delete action of the grid called `UserFacade::delete()` that removed any account; nothing asked whether it is the last
 * active administrator (the rule `LastAdministratorRule` did not exist in bb).
 * Fix: `UserFacade::delete()` asks `LastAdministratorService` inside its transaction and answers `AdminUserDeleteResult::LastAdministrator`
 * (the same for the deactivation in the form and in the list, and for taking the role Admin away).
 * Found: 2026-12-23, by the comparison with web-project (the template has the protection).
 * Fails without the fix: the account is deleted and the same request ends with a BadRequestException "Not logged in" (the session user is gone).
 */
class TheLastAdministratorCanBeDeletedCest
{
    public function theOnlyAdministratorStaysAndTheAdministratorIsToldWhy(RegressionTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($admin);
        $id = $admin->id;
        $uuid = $admin->uuid->toString();

        $I->loginAsAdmin();
        $I->amOnPage(
            '/admin.user.list/?' . http_build_query(
                [
                    'grid-__id' => $uuid,
                    'grid-__key' => 'delete',
                    'do' => 'grid-actionCallback',
                ],
            ),
        );

        $I->seeResponseCodeIs(200);
        $I->assertNotNull($I->reload(UserEntity::class, $id), 'The last administrator was deleted.');
        $I->see('Poslední aktivní správce musí zůstat aktivní a mít roli Admin.');
    }
}
