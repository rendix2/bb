<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Tests\Support\FunctionalTester;

/**
 * The row actions of the two role grids over real HTTP (the in-process suites do not see what the debug mode of the web makes fatal):
 * a role is deleted in the list of the roles, and given to a user and taken away in the edit of the user.
 */
class AdminRoleGridActionsCest
{
    /** @var list<int> the ids of the roles made by the test */
    private array $roleIds;

    public function _before(FunctionalTester $I) : void
    {
        $this->roleIds = [];
    }

    public function _after(FunctionalTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();

        foreach ($this->roleIds as $id) {
            $role = $em->find(RoleEntity::class, $id);

            if ($role !== null) {
                $em->remove($role);
            }
        }

        $em->flush();
        $this->roleIds = [];
    }

    public function aRoleIsDeletedInTheList(FunctionalTester $I) : void
    {
        $id = $this->createRole($I)->id;
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $I->amOnPage(
            '/admin.role.list/?' . http_build_query(
                [
                    'grid-__id' => $id,
                    'grid-__key' => 'delete',
                    'do' => 'grid-actionCallback',
                ],
            ),
        );

        $I->seePageIsOk('delete');
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();
        $I->assertNull($em->find(RoleEntity::class, $id), 'The role was not deleted.');
    }

    public function aRoleIsGivenToUserAndTakenAway(FunctionalTester $I) : void
    {
        $role = $this->createRole($I);
        $roleId = $role->id;
        $user = $I->createUser('rolegrid');
        $userId = $user->id;
        $page = '/admin.user.edit/' . $user->uuid->toString() . '?';
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $this->roleAction($I, $page, 'addRole', $roleId);
        $I->assertContains($role->name, $this->roleNames($I, $userId));

        $this->roleAction($I, $page, 'deleteRole', $roleId);
        $I->assertNotContains($role->name, $this->roleNames($I, $userId));
    }

    public function theRoleAdminIsNotTakenFromTheLastAdministrator(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);
        $em = $I->grabService(EntityManagerDecorator::class);
        $admin = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $role = $em->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $I->assertNotNull($role);
        $adminId = $admin->id;

        $this->roleAction($I, '/admin.user.edit/' . $admin->uuid->toString() . '?', 'deleteRole', $role->id);

        $I->seeInSource('Poslední aktivní správce musí zůstat aktivní a mít roli Admin.');
        $I->assertContains(BuiltInRole::Admin->value, $this->roleNames($I, $adminId));
    }

    private function roleAction(FunctionalTester $I, string $page, string $key, int $roleId) : void
    {
        $I->amOnPage(
            $page . http_build_query(
                [
                    'rolesGrid-__id' => $roleId,
                    'rolesGrid-__key' => $key,
                    'do' => 'rolesGrid-actionCallback',
                ],
            ),
        );
        $I->seePageIsOk($key);
    }

    private function createRole(FunctionalTester $I) : RoleEntity
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $role = new RoleEntity();
        $role->name = 'GridRole' . random_int(100000, 999999);
        $role->description = 'A role of a test';
        $em->persist($role);
        $em->flush();
        $this->roleIds[] = $role->id;

        return $role;
    }

    /**
     * @return list<string>
     */
    private function roleNames(FunctionalTester $I, int $userId) : array
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();
        $user = $em->find(UserEntity::class, $userId);
        $I->assertNotNull($user);

        return array_values(array_map(static fn (RoleEntity $role) : string => $role->name, $user->roles->toArray()));
    }
}
