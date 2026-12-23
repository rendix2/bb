<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use App\Model\Entity\RoleEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * The role Admin stays, under its name.
 *
 * Symptom: an administrator could delete or rename the role Admin in the list of the roles (row button, quick edit) or rename it in its form;
 * `isInRole('Admin')` then holds for nobody and nobody can administer the forum.
 * Cause: nothing asked whether the role is the built in one (the rule `ProtectedRoleRule` of the template was not in bb).
 * Fix: `AdminRoleDeleteFacade` and `AdminRoleRenameFacade` (from web-project) ask `ProtectedRoleRule`; the grid also hides the buttons.
 * Found: 2026-12-23, writing the HTTP tests of the role grids.
 * Fails without the fix: the role is gone or has the new name.
 */
class TheRoleAdminCanBeDeletedOrRenamedCest
{
    public function theDeleteOfTheListKeepsIt(RegressionTester $I) : void
    {
        $this->adminRoleStays(
            $I,
            static function (RoleEntity $role) use ($I) : void {
                $I->amOnPage(
                    '/admin.role.list/?' . http_build_query(
                        [
                            'grid-__id' => $role->id,
                            'grid-__key' => 'delete',
                            'do' => 'grid-actionCallback',
                        ],
                    ),
                );
            },
        );
    }

    public function theQuickEditOfTheListKeepsItsName(RegressionTester $I) : void
    {
        $other = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Normal->value]);
        $I->assertNotNull($other);
        $otherId = $other->id;

        $this->adminRoleStays(
            $I,
            static function (RoleEntity $role) use ($I, $otherId) : void {
                // the grid draws the form for the other role only: the id in the request is forged
                $I->amOnPage('/admin.role.list/?grid-id=' . $otherId . '&do=grid-inlineEdit');
                $I->submitForm(
                    Locator::find('form', ['id' => 'frm-grid-filter']),
                    [
                        'inline_edit' => [
                            '_id' => (string) $role->id,
                            'name' => 'Boss',
                        ]],
                    'inline_edit[submit]',
                );
            },
        );
    }

    public function itsFormKeepsItsName(RegressionTester $I) : void
    {
        $this->adminRoleStays(
            $I,
            static function (RoleEntity $role) use ($I) : void {
                $I->amOnPage('/admin.role.edit/default/' . $role->id);
                $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), ['name' => 'Boss'], 'send');
            },
        );
    }

    /**
     * @param callable(RoleEntity): void $request
     */
    private function adminRoleStays(RegressionTester $I, callable $request) : void
    {
        $I->loginAsAdmin();
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($role);
        $id = $role->id;

        // the role of all tests: whatever goes wrong here is rolled back
        $I->em()->getConnection()->beginTransaction();

        try {
            try {
                $request($role);
            } catch (BadRequestException $exception) {
                // the grid refuses the forged request itself (SecuredDatagrid)
                $I->assertSame(403, $exception->getHttpCode());
            }

            $I->em()->clear();

            $I->assertSame(BuiltInRole::Admin->value, $I->em()->find(RoleEntity::class, $id)?->name);
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }
}
