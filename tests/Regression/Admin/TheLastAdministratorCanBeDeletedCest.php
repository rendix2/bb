<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use App\Model\Entity\UserEntity;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * The last active administrator is not deleted from the list of the users.
 *
 * Symptom: the administrator deleted his own account (the only administrator) in the list of the users and nobody could administer the forum.
 * Cause: the delete action of the grid called `UserFacade::delete()` that removed any account; nothing asked whether it is the last
 * active administrator (the rule `LastAdministratorRule` did not exist in bb).
 * Fix: `AccountDeletionFacade` asks `LastAdministratorService` inside its transaction (Integration/AccountDeletionFacadeCest), and since
 * the list offers no deletion of the own account (`OwnAccountRule`) the grid refuses the request before the facade is asked. The only
 * administrator who can send it is the last one himself.
 * Found: 2026-12-23, by the comparison with web-project (the template has the protection).
 * Fails without the fix: the account is deleted (with both the condition of the row and the question of the facade taken out).
 */
class TheLastAdministratorCanBeDeletedCest
{
    public function theOnlyAdministratorStays(RegressionTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($admin);
        $id = $admin->id;
        $uuid = $admin->uuid->toString();

        $I->loginAsAdmin();
        $code = null;

        try {
            $I->amOnPage(
                '/admin.user.list/?' . http_build_query(
                    [
                        'grid-__id' => $uuid,
                        'grid-__key' => 'delete',
                        'do' => 'grid-actionCallback',
                    ],
                ),
            );
        } catch (BadRequestException $exception) {
            $code = $exception->getHttpCode();
        }

        $I->assertNotNull($I->reload(UserEntity::class, $id), 'The last administrator was deleted.');
        $I->assertSame(403, $code);
    }
}
