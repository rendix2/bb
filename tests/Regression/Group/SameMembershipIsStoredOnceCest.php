<?php declare(strict_types=1);

namespace Tests\Regression\Group;

use App\Model\Entity\GroupEntity;
use App\Model\Entity\UserGroupMemberEntity;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Tests\Support\RegressionTester;

/**
 * Symptom: the same user could be a member of the same group twice
 * Cause: the table group_member had its own id and no unique key over user and group
 * Fix: the primary key of group_member is (user_id, group_id)
 * Found: 2026-11-19
 * Fails without the fix: not run (the old table is gone with its migration); without the key the second insert throws nothing
 */
class SameMembershipIsStoredOnceCest
{
    public function theSameMembershipCannotBeStoredTwice(RegressionTester $I) : void
    {
        $em = $I->em();
        $connection = $em->getConnection();
        $connection->beginTransaction();

        try {
            $user = $I->createUser('GroupMember');

            $group = new GroupEntity();
            $group->name = 'Test group';
            $em->persist($group);

            $first = new UserGroupMemberEntity();
            $first->user = $user;
            $first->group = $group;
            $em->persist($first);
            $em->flush();

            $I->assertNotNull($I->reload(UserGroupMemberEntity::class, ['user' => $user->id, 'group' => $group->id]));

            $duplicate = $em->getConnection()->createQueryBuilder()
                ->insert('group_member')
                ->values(['user_id' => ':user', 'group_id' => ':group', 'created_at' => 'now()'])
                ->setParameter('user', $user->id)
                ->setParameter('group', $group->id);

            $I->expectThrowable(
                UniqueConstraintViolationException::class,
                fn () => $duplicate->executeStatement(),
            );
        } finally {
            // nothing of the test stays in the database
            $connection->rollBack();
            $em->clear();
        }
    }

}
