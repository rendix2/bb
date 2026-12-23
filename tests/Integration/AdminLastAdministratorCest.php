<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserDeleteResult;
use App\Model\Enum\AdminUserRoleResult;
use App\Model\Enum\AdminUserUpdateResult;
use App\Model\Enum\BuiltInRole;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use App\Model\Facade\UserFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Tests\Support\IntegrationTester;

/**
 * The last active administrator stays one: he is not deactivated, not deleted and the role Admin is not taken from him; another active
 * administrator makes all of it possible, an inactive one does not count.
 *
 * The fixture account `TestUsername` is the only administrator of the test database, so every case that touches it runs inside a transaction
 * that is ROLLED BACK. The race of two administrators who take each other away at the same moment is watched by `Concurrency/LastAdministratorCest`
 * of the template (web-project); bb has no Concurrency suite yet.
 */
class AdminLastAdministratorCest
{
    public function theLastAdministratorIsNotDeactivatedAndNothingElseOfHimChanges(IntegrationTester $I) : void
    {
        $admin = $this->fixtureAdministrator($I);
        $id = $admin->id;
        $uuid = $admin->uuid->toString();
        $name = $admin->name;

        $this->rolledBack(
            $I,
            function () use ($I, $id, $uuid, $name, $admin) : void {
                $result = $I->grabService(UserFacade::class)->update($uuid, $this->values($admin, 'Changed', false));

                $I->assertSame(AdminUserUpdateResult::LastAdministrator, $result);
                $reloaded = $I->reload(UserEntity::class, $id);
                $I->assertNotNull($reloaded);
                $I->assertTrue($reloaded->isActive);
                $I->assertSame($name, $reloaded->name, 'A refused update changed the other fields.');
            },
        );
    }

    public function theLastAdministratorMayStillBeRenamedWhileActive(IntegrationTester $I) : void
    {
        $admin = $this->fixtureAdministrator($I);
        $id = $admin->id;
        $uuid = $admin->uuid->toString();

        $this->rolledBack(
            $I,
            function () use ($I, $id, $uuid, $admin) : void {
                $result = $I->grabService(UserFacade::class)->update($uuid, $this->values($admin, 'Renamed', true));

                $I->assertSame(AdminUserUpdateResult::Saved, $result);
                $I->assertSame('Renamed', $I->reload(UserEntity::class, $id)?->name);
            },
        );
    }

    public function anAdministratorIsDeactivatedWhenAnotherActiveOneRemains(IntegrationTester $I) : void
    {
        $other = $I->createUser('lastadmother', true, BuiltInRole::Admin->value);
        $id = $other->id;
        $uuid = $other->uuid->toString();

        $result = $I->grabService(UserFacade::class)->update($uuid, $this->values($other, $other->name, false));

        $I->assertSame(AdminUserUpdateResult::Saved, $result);
        $I->assertFalse($I->reload(UserEntity::class, $id)?->isActive);
    }

    public function anInactiveAdministratorIsNotCountedAsAnotherOne(IntegrationTester $I) : void
    {
        $I->createUser('lastadminactive', false, BuiltInRole::Admin->value);
        $admin = $this->fixtureAdministrator($I);
        $uuid = $admin->uuid->toString();

        $this->rolledBack(
            $I,
            function () use ($I, $uuid, $admin) : void {
                $result = $I->grabService(UserFacade::class)->update($uuid, $this->values($admin, $admin->name, false));

                $I->assertSame(AdminUserUpdateResult::LastAdministrator, $result);
            },
        );
    }

    public function aUserThatIsNotAnAdministratorIsAlwaysDeactivated(IntegrationTester $I) : void
    {
        $user = $I->createUser('lastadmnormal', true, BuiltInRole::Normal->value);
        $id = $user->id;

        $result = $I->grabService(UserFacade::class)->update($user->uuid->toString(), $this->values($user, $user->name, false));

        $I->assertSame(AdminUserUpdateResult::Saved, $result);
        $I->assertFalse($I->reload(UserEntity::class, $id)?->isActive);
    }

    public function theLastAdministratorIsNotDeleted(IntegrationTester $I) : void
    {
        $admin = $this->fixtureAdministrator($I);
        $id = $admin->id;

        $this->rolledBack(
            $I,
            function () use ($I, $id, $admin) : void {
                $result = $I->grabService(UserFacade::class)->delete($admin);

                $I->assertSame(AdminUserDeleteResult::LastAdministrator, $result);
                $I->assertNotNull($I->reload(UserEntity::class, $id), 'The last administrator was deleted.');
            },
        );
    }

    public function anAdministratorIsDeletedWhenAnotherActiveOneRemains(IntegrationTester $I) : void
    {
        $other = $I->createUser('lastadmdel', true, BuiltInRole::Admin->value);
        $id = $other->id;

        $result = $I->grabService(UserFacade::class)->delete($other);

        $I->assertSame(AdminUserDeleteResult::Deleted, $result);
        $I->assertNull($I->reload(UserEntity::class, $id));
    }

    public function aUserThatIsNotAnAdministratorIsAlwaysDeleted(IntegrationTester $I) : void
    {
        $user = $I->createUser('lastadmdelnormal', true, BuiltInRole::Normal->value);
        $id = $user->id;

        $result = $I->grabService(UserFacade::class)->delete($user);

        $I->assertSame(AdminUserDeleteResult::Deleted, $result);
        $I->assertNull($I->reload(UserEntity::class, $id));
    }

    public function theAdminRoleIsNotTakenFromTheLastActiveAdministrator(IntegrationTester $I) : void
    {
        $admin = $this->fixtureAdministrator($I);
        $role = $this->role($I, BuiltInRole::Admin->value);
        $id = $admin->id;

        $this->rolledBack(
            $I,
            function () use ($I, $id, $admin, $role) : void {
                $result = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($admin, $role);

                $I->assertSame(AdminUserRoleResult::LastAdministrator, $result);
                $I->assertContains(BuiltInRole::Admin->value, $this->roleNames($I, $id));
                $I->assertNull($I->reload(UserEntity::class, $id)?->updatedAt, 'A refused change touched the account.');
            },
        );
    }

    public function theAdminRoleIsTakenFromAnAdministratorWhoIsNotTheLastOne(IntegrationTester $I) : void
    {
        $other = $I->createUser('lastadmrole', true, BuiltInRole::Admin->value);
        $role = $this->role($I, BuiltInRole::Admin->value);
        $id = $other->id;

        $result = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($other, $role);

        $I->assertSame(AdminUserRoleResult::Changed, $result);
        $I->assertSame([], $this->roleNames($I, $id));
        $I->assertNotNull($I->reload(UserEntity::class, $id)?->updatedAt);
    }

    public function anotherRoleIsTakenFromTheLastAdministrator(IntegrationTester $I) : void
    {
        $admin = $this->fixtureAdministrator($I);
        $id = $admin->id;
        $normal = $this->role($I, BuiltInRole::Normal->value);
        $admin->addRoleEntity($normal);
        $I->em()->flush();

        $this->rolledBack(
            $I,
            function () use ($I, $id, $admin, $normal) : void {
                $result = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($admin, $normal);

                $I->assertSame(AdminUserRoleResult::Changed, $result);
                $I->assertContains(BuiltInRole::Admin->value, $this->roleNames($I, $id));
            },
        );
    }

    /**
     * The account of all tests: a case that changes it is rolled back, whatever goes wrong.
     *
     * @param callable(): void $case
     */
    private function rolledBack(IntegrationTester $I, callable $case) : void
    {
        $I->em()->getConnection()->beginTransaction();

        try {
            $case();
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    private function fixtureAdministrator(IntegrationTester $I) : UserEntity
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($admin, 'The fixture administrator is missing.');

        return $admin;
    }

    private function values(UserEntity $user, string $name, bool $isActive) : EditUserValues
    {
        $values = new EditUserValues();
        $values->name = $name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->email = $user->email;
        $values->password = '';
        $values->isActive = $isActive;

        return $values;
    }

    private function role(IntegrationTester $I, string $name) : RoleEntity
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => $name]);
        $I->assertNotNull($role, 'The fixture role ' . $name . ' is missing.');

        return $role;
    }

    /**
     * @return list<string>
     */
    private function roleNames(IntegrationTester $I, int $userId) : array
    {
        $user = $I->reload(UserEntity::class, $userId);
        $I->assertNotNull($user);

        return array_values(array_map(static fn (RoleEntity $role) : string => $role->name, $user->roles->toArray()));
    }
}
