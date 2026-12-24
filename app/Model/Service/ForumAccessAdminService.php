<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\ForumPermissions;
use App\Model\Entity\GroupEntity;
use App\Model\Entity\GroupForumPermissionEntity;
use App\Model\Entity\GroupModeratorEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserForumPermissionEntity;
use App\Model\Entity\UserGroupMemberEntity;
use App\Model\Entity\UserModeratorEntity;
use App\Model\Enum\ForumGrantChange;
use App\Model\Rule\ForumGrantRule;
use App\Model\Rule\NameRule;
use Nette\Utils\Strings;
use Psr\Clock\ClockInterface;

/**
 * The administration of groups and of the access to forums (slice 7b). The permissions of a user in a forum are the defaults
 * of the forum plus the grants of his groups (group_forum) and his own (user_forum), they only add (ForumPermissionService).
 * A grant without any flag adds nothing, so it is deleted. A group has no moderator of its own (user decision 2026-11-24),
 * a group or a user moderates forums (group_moderator, moderator_user).
 */
class ForumAccessAdminService
{
    public const string ERROR_GROUP_NAME = 'admin-access.error.groupName';
    public const string ERROR_GROUP_EXISTS = 'admin-access.error.groupExists';
    public const string ERROR_UNKNOWN_USER = 'admin-access.error.unknownUser';
    public const string ERROR_ALREADY_MEMBER = 'admin-access.error.alreadyMember';
    public const string ERROR_ALREADY_MODERATOR = 'admin-access.error.alreadyModerator';

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly ForumGrantRule $forumGrantRule,
        private readonly NameRule $nameRule,
    )
    {
    }

    public function saveGroup(?GroupEntity $group, string $name) : GroupEntity
    {
        $name = Strings::trim($name);

        if (!$this->nameRule->isValid($name, 255)) {
            throw new AdminException(self::ERROR_GROUP_NAME);
        }

        $same = $this->em
            ->getRepository(GroupEntity::class)
            ->createQueryBuilder('_g')
            ->select('COUNT(_g.id)')
            ->where('LOWER(_g.name) = :name')
            ->setParameter('name', Strings::lower($name));

        if ($group !== null) {
            $same->andWhere('_g.id != :id')->setParameter('id', $group->id);
        }

        if ((int) $same->getQuery()->getSingleScalarResult() > 0) {
            throw new AdminException(self::ERROR_GROUP_EXISTS, ['name' => $name]);
        }

        if ($group === null) {
            $group = new GroupEntity($this->clock->now());
            $this->em->persist($group);
        } else {
            $group->updatedAt = $this->clock->now();
        }

        $group->name = $name;
        $this->em->flush();

        return $group;
    }

    /**
     * Deletes the group with its memberships, grants and moderation (the foreign keys cascade); the users stay.
     */
    public function deleteGroup(GroupEntity $group) : void
    {
        $this->em->remove($group);
        $this->em->flush();
    }

    /**
     * @return list<UserEntity>
     */
    public function members(GroupEntity $group) : array
    {
        /** @var list<UserEntity> $result */
        $result = $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_u')
            ->innerJoin(UserGroupMemberEntity::class, '_m', 'WITH', '_m.user = _u')
            ->where('_m.group = :group')
            ->setParameter('group', $group)
            ->addSelect('LOWER(_u.username) AS HIDDEN sortName')
            ->orderBy('sortName', 'ASC')
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function addMember(GroupEntity $group, string $username) : UserEntity
    {
        $user = $this->user($username);

        $count = $this->em
            ->getRepository(UserGroupMemberEntity::class)
            ->count(
                [
                    'group' => $group,
                    'user' => $user,
                ],
            );

        if ($count > 0) {
            throw new AdminException(self::ERROR_ALREADY_MEMBER, ['username' => $user->username]);
        }

        $member = new UserGroupMemberEntity($this->clock->now());
        $member->group = $group;
        $member->user = $user;
        $this->em->persist($member);
        $this->em->flush();

        return $user;
    }

    public function removeMember(GroupEntity $group, UserEntity $user) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserGroupMemberEntity::class, '_m')
            ->where('_m.group = :group')
            ->andWhere('_m.user = :user')
            ->setParameter('group', $group)
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    /**
     * The grants and moderation of the group in every forum.
     *
     * @return array<int, array{permissions: ForumPermissions, moderator: bool}> forum id =>
     */
    public function groupAccess(GroupEntity $group) : array
    {
        $access = [];

        foreach ($this->em->getRepository(GroupForumPermissionEntity::class)->findBy(['group' => $group]) as $grant) {
            $access[$grant->forum->id] = [
                'permissions' => $grant->permissions,
                'moderator' => false,
            ];
        }

        foreach ($this->em->getRepository(GroupModeratorEntity::class)->findBy(['group' => $group]) as $moderator) {
            $access[$moderator->forum->id] ??= [
                'permissions' => new ForumPermissions(),
                'moderator' => false,
            ];
            $access[$moderator->forum->id]['moderator'] = true;
        }

        return $access;
    }

    /**
     * Sets the grant and the moderation of the group in one forum (an empty grant is deleted).
     */
    public function setGroupAccess(GroupEntity $group, ForumEntity $forum, ForumPermissions $permissions, bool $moderator) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($group, $forum, $permissions, $moderator) : void {
                    /** @var ?GroupForumPermissionEntity $grant */
                    $grant = $this->em
                        ->getRepository(GroupForumPermissionEntity::class)
                        ->createQueryBuilder('_groupForumPermission')
                        ->where('_groupForumPermission.group = :group')
                        ->setParameter('group', $group)
                        ->andWhere('_groupForumPermission.forum = :forum')
                        ->setParameter('forum', $forum)
                        ->getQuery()
                        ->getOneOrNullResult();

                    $change = $this->forumGrantRule->changeOfGrant($permissions->isEmpty(), $grant !== null);

                    if ($change === ForumGrantChange::Delete) {
                        $this->em->remove($grant);
                    } elseif ($change === ForumGrantChange::Create) {
                        $grant = new GroupForumPermissionEntity($this->clock->now());
                        $grant->group = $group;
                        $grant->forum = $forum;
                        $grant->permissions = $permissions;
                        $this->em->persist($grant);
                    } elseif ($change === ForumGrantChange::Update) {
                        $grant->permissions = $permissions;
                        $grant->updatedAt = $this->clock->now();
                    }

                    /** @var ?GroupModeratorEntity $moderation */
                    $moderation = $this->em
                        ->getRepository(GroupModeratorEntity::class)
                        ->createQueryBuilder('_groupModerator')
                        ->where('_groupModerator.group = :group')
                        ->setParameter('group', $group)
                        ->andWhere('_groupModerator.forum = :forum')
                        ->setParameter('forum', $forum)
                        ->getQuery()
                        ->getOneOrNullResult();

                    $moderationChange = $this->forumGrantRule->changeOfModeration($moderator, $moderation !== null);

                    if ($moderationChange === ForumGrantChange::Create) {
                        $moderation = new GroupModeratorEntity($this->clock->now());
                        $moderation->group = $group;
                        $moderation->forum = $forum;
                        $this->em->persist($moderation);
                    } elseif ($moderationChange === ForumGrantChange::Delete) {
                        $this->em->remove($moderation);
                    }

                    $this->em->flush();
                },
            );
    }

    /**
     * @return list<UserModeratorEntity>
     */
    public function userModerators(ForumEntity $forum) : array
    {
        /** @var list<UserModeratorEntity> $result */
        $result = $this->em
            ->getRepository(UserModeratorEntity::class)
            ->createQueryBuilder('_m')
            ->select('_m', '_u')
            ->innerJoin('_m.user', '_u')
            ->where('_m.forum = :forum')
            ->setParameter('forum', $forum)
            ->addSelect('LOWER(_u.username) AS HIDDEN sortName')
            ->orderBy('sortName', 'ASC')
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function addUserModerator(ForumEntity $forum, string $username) : UserEntity
    {
        $user = $this->user($username);

        $count = $this->em
            ->getRepository(UserModeratorEntity::class)
            ->count(
                [
                    'forum' => $forum,
                    'user' => $user,
                ],
            );

        if ($count > 0) {
            throw new AdminException(self::ERROR_ALREADY_MODERATOR, ['username' => $user->username]);
        }

        $moderator = new UserModeratorEntity($this->clock->now());
        $moderator->forum = $forum;
        $moderator->user = $user;
        $this->em->persist($moderator);
        $this->em->flush();

        return $user;
    }

    public function removeUserModerator(UserModeratorEntity $moderator) : void
    {
        $this->em->remove($moderator);
        $this->em->flush();
    }

    /**
     * @return list<UserForumPermissionEntity>
     */
    public function userGrants(ForumEntity $forum) : array
    {
        /** @var list<UserForumPermissionEntity> $result */
        $result = $this->em
            ->getRepository(UserForumPermissionEntity::class)
            ->createQueryBuilder('_g')
            ->select('_g', '_u')
            ->innerJoin('_g.user', '_u')
            ->where('_g.forum = :forum')
            ->setParameter('forum', $forum)
            ->addSelect('LOWER(_u.username) AS HIDDEN sortName')
            ->orderBy('sortName', 'ASC')
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Sets the own grant of the user in the forum (an empty one is deleted).
     */
    public function setUserGrant(ForumEntity $forum, string $username, ForumPermissions $permissions) : UserEntity
    {
        $user = $this->user($username);
        /** @var ?UserForumPermissionEntity $grant */
        $grant = $this->em
            ->getRepository(UserForumPermissionEntity::class)
            ->createQueryBuilder('_userForumPermission')
            ->where('_userForumPermission.forum = :forum')
            ->setParameter('forum', $forum)
            ->andWhere('_userForumPermission.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();

        $change = $this->forumGrantRule->changeOfGrant($permissions->isEmpty(), $grant !== null);

        if ($change === ForumGrantChange::Delete) {
            $this->em->remove($grant);
        } elseif ($change === ForumGrantChange::Create) {
            $grant = new UserForumPermissionEntity($this->clock->now());
            $grant->forum = $forum;
            $grant->user = $user;
            $grant->permissions = $permissions;
            $this->em->persist($grant);
        } elseif ($change === ForumGrantChange::Update) {
            $grant->permissions = $permissions;
            $grant->updatedAt = $this->clock->now();
        }

        $this->em->flush();

        return $user;
    }

    private function user(string $username) : UserEntity
    {
        return $this->em->getRepository(UserEntity::class)->findOneByUsername(Strings::trim($username))
            ?? throw new AdminException(self::ERROR_UNKNOWN_USER, ['username' => Strings::trim($username)]);
    }
}
