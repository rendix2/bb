<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\FunctionalTester;

/**
 * The row actions of the two role grids over real HTTP (the in-process suites do not see what the debug mode of the web makes fatal):
 * a role is deleted in the list of the roles, and given to a user and taken away in the edit of the user. The role Admin is neither deleted
 * nor renamed, whatever request is forged; `_after` puts it and its place at the fixture administrator back,
 * so a failure here does not break the other tests.
 */
class AdminRoleGridActionsCest
{
    /** @var list<int> the ids of the roles made by the test */
    private array $roleIds;

    private int $adminRoleId;

    public function _before(FunctionalTester $I) : void
    {
        $this->roleIds = [];
        $role = $I->grabService(EntityManagerDecorator::class)->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($role);
        $this->adminRoleId = $role->id;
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
        $this->restoreAdministrator($I);
    }

    public function aRoleIsRenamedByTheQuickEditOfTheList(FunctionalTester $I) : void
    {
        $role = $this->createRole($I);
        $id = $role->id;
        $name = 'renamed' . $id;
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $I->amOnPage('/admin.role.list/?grid-id=' . $id . '&do=grid-inlineEdit');
        $I->submitForm(Locator::find('form', ['id' => 'frm-grid-filter']), ['inline_edit' => ['name' => $name]], 'inline_edit[submit]');

        $I->seePageIsOk('quick edit of a role');
        $I->assertSame($name, $this->roleName($I, $id));
    }

    public function theRoleAdminIsNotDeleted(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $I->amOnPage(
            '/admin.role.list/?' . http_build_query(
                [
                    'grid-__id' => $this->adminRoleId,
                    'grid-__key' => 'delete',
                    'do' => 'grid-actionCallback',
                ],
            ),
        );
        // SecuredDatagrid; the debug mode of the web server of the tests shows the 403 as a Tracy page
        $I->seeInTitle('Forbidden #403');

        $I->assertSame(BuiltInRole::Admin->value, $this->roleName($I, $this->adminRoleId));
    }

    public function theRoleAdminIsNotRenamedByTheQuickEditOfTheList(FunctionalTester $I) : void
    {
        $other = $this->createRole($I);
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        // the grid draws the form for the other role only: the id in the request is forged
        $I->amOnPage('/admin.role.list/?grid-id=' . $other->id . '&do=grid-inlineEdit');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-grid-filter']),
            [
                'inline_edit' => [
                    '_id' => (string) $this->adminRoleId,
                    'name' => 'Boss',
                ]],
            'inline_edit[submit]',
        );

        $I->assertSame(BuiltInRole::Admin->value, $this->roleName($I, $this->adminRoleId));
        // SecuredDatagrid; the debug mode of the web server of the tests shows the 403 as a Tracy page
        $I->seeInTitle('Forbidden #403');
    }

    public function theRoleAdminIsNotRenamedByItsForm(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);
        $I->amOnPage('/admin.role.edit/default/' . $this->adminRoleId);

        $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), ['name' => 'Boss'], 'send');

        $I->assertSame(BuiltInRole::Admin->value, $this->roleName($I, $this->adminRoleId));
        $I->seePageIsOk('the form of the role Admin');
        $I->seeInSource('Roli Admin nelze přejmenovat.');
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

    private function roleName(FunctionalTester $I, int $id) : ?string
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();

        return $em->find(RoleEntity::class, $id)?->name;
    }

    private function restoreAdministrator(FunctionalTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();
        $role = $em->find(RoleEntity::class, $this->adminRoleId);

        if ($role === null) {
            // by DBAL: a role made through the ORM here would be deleted again by CleanupTestData
            $em->getConnection()
                ->insert(
                    'role',
                    [
                        'name' => BuiltInRole::Admin->value,
                        'description' => 'Admin role. This role can do everything!',
                        'created_at' => date('c'),
                    ]
                );
            $role = $em->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
            $I->assertNotNull($role);
        } else {
            $role->name = BuiltInRole::Admin->value;
        }

        $admin = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);

        if ($admin !== null && !$admin->roles->contains($role)) {
            $admin->addRoleEntity($role);
        }

        $em->flush();
    }

    private function createRole(FunctionalTester $I) : RoleEntity
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $role = new RoleEntity(new DateTimeImmutable());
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
