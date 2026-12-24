<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: deleting a role deleted every user who had it
 * Cause: cascade "remove" on the ManyToMany removed the entities on the other side, not the rows of user_role
 * Fix: no cascade "remove" on a ManyToMany, only user_role is deleted
 * Found: 2026-11-19
 * Fails without the fix: with cascade remove on RoleEntity the user is gone
 */
class DeletingARoleKeepsItsUsersCest
{
    public function deletingRoleKeepsItsUsers(RegressionTester $I) : void
    {
        $em = $I->em();
        $connection = $em->getConnection();
        $connection->beginTransaction();

        try {
            $user = $I->createUser('RoleUsers');

            $role = new RoleEntity(new DateTimeImmutable());
            $role->name = 'Test role';
            $role->description = 'Role of RoleUsersCest';
            $user->addRoleEntity($role);
            $em->persist($role);
            $em->flush();

            $userId = $user->id;
            $em->remove($role);
            $em->flush();

            $I->assertNotNull($I->reload(UserEntity::class, $userId), 'Deleting the role deleted its user.');
            $I->assertSame(
                0,
                (int) $connection->createQueryBuilder()
                    ->select('COUNT(*)')
                    ->from('user_role')
                    ->where('user_id = :user')
                    ->setParameter('user', $userId)
                    ->executeQuery()
                    ->fetchOne(),
                'The join row of the deleted role stayed.',
            );
        } finally {
            // nothing of the test stays in the database
            $connection->rollBack();
            $em->clear();
        }
    }
}
