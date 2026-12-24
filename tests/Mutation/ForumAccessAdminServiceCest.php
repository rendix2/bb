<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\ForumPermissions;
use App\Model\Entity\GroupEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserForumPermissionEntity;
use App\Model\Entity\UserModeratorEntity;
use App\Model\Service\AdminException;
use App\Model\Service\ForumAccessAdminService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The access of a group holds its own forums only, a moderation alone grants nothing and a grant alone moderates nothing; the lists
 * of members, moderators and grants hold everybody, and a refusal names who or what it is about.
 *
 * Target: app/Model/Service/ForumAccessAdminService.php
 * Missed because: the tests had one group, one forum and one user
 * Found: 2026-12-24 by `make infection`
 */
class ForumAccessAdminServiceCest
{
    public function theAccessOfGroupIsItsOwn(MutationTester $I) : void
    {
        $service = $I->grabService(ForumAccessAdminService::class);
        $group = $service->saveGroup(null, 'Mutation access A');
        $other = $service->saveGroup(null, 'Mutation access B');
        [$both, $moderated, $granted, $foreign] = [$this->forum($I), $this->forum($I), $this->forum($I), $this->forum($I)];
        $permissions = new ForumPermissions();
        $permissions->topicAdd = true;

        $service->setGroupAccess($group, $both, $permissions, true);
        $service->setGroupAccess($group, $moderated, new ForumPermissions(), true);
        $service->setGroupAccess($group, $granted, $permissions, false);
        $service->setGroupAccess($other, $foreign, $permissions, true);
        $I->em()->clear();
        $group = $I->em()->find(GroupEntity::class, $group->id) ?? $I->fail('No group.');

        $access = $service->groupAccess($group);
        ksort($access);

        $I->assertSame([$both->id, $moderated->id, $granted->id], array_keys($access));
        $I->assertSame([true, true, false], array_column($access, 'moderator'));
        $I->assertSame([true, false, true], array_map(static fn (array $row) : bool => $row['permissions']->topicAdd, array_values($access)));
    }

    public function theListsHoldEverybodyByName(MutationTester $I) : void
    {
        $service = $I->grabService(ForumAccessAdminService::class);
        $group = $service->saveGroup(null, 'Mutation lists');
        $forum = $this->forum($I);
        $second = $I->createUser('mutlistb');
        $first = $I->createUser('mutlista');
        $permissions = new ForumPermissions();
        $permissions->topicAdd = true;

        foreach ([$second, $first] as $user) {
            $service->addMember($group, $user->username);
            $service->addUserModerator($forum, $user->username);
            $service->setUserGrant($forum, $user->username, $permissions);
        }

        $ids = [$first->id, $second->id];
        $I->assertSame($ids, array_map(static fn (UserEntity $user) : int => $user->id, $service->members($group)));
        $I->assertSame($ids, array_map(static fn (UserModeratorEntity $row) : int => $row->user->id, $service->userModerators($forum)));
        $I->assertSame($ids, array_map(static fn (UserForumPermissionEntity $row) : int => $row->user->id, $service->userGrants($forum)));
    }

    public function memberOfOneGroupAndModeratorOfOneForumCanBeAddedElsewhere(MutationTester $I) : void
    {
        $service = $I->grabService(ForumAccessAdminService::class);
        $user = $I->createUser('mutelsewhere');

        foreach (['Mutation elsewhere A', 'Mutation elsewhere B'] as $name) {
            $group = $service->saveGroup(null, $name);
            $forum = $this->forum($I);

            $I->assertSame($user->id, $service->addMember($group, $user->username)->id);
            $I->assertSame($user->id, $service->addUserModerator($forum, $user->username)->id);
        }
    }

    public function refusalNamesWhatItIsAbout(MutationTester $I) : void
    {
        $service = $I->grabService(ForumAccessAdminService::class);
        $group = $service->saveGroup(null, 'Mutation refusals');
        $forum = $this->forum($I);
        $user = $I->createUser('mutrefused');
        $service->addMember($group, $user->username);
        $service->addUserModerator($forum, $user->username);

        $this->seeRefusal($I, ['name' => 'Mutation refusals'], static fn () => $service->saveGroup(null, 'Mutation refusals'));
        $this->seeRefusal($I, ['username' => $user->username], static fn () => $service->addMember($group, $user->username));
        $this->seeRefusal($I, ['username' => $user->username], static fn () => $service->addUserModerator($forum, $user->username));
        $this->seeRefusal($I, ['username' => 'nobody-here'], static fn () => $service->addMember($group, ' nobody-here '));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function seeRefusal(MutationTester $I, array $parameters, callable $call) : void
    {
        try {
            $call();
            $I->fail('Not refused.');
        } catch (AdminException $exception) {
            $I->assertSame($parameters, $exception->parameters);
        }
    }

    private function forum(MutationTester $I) : ForumEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mutation category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mutation forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);
        $I->em()->flush();

        return $forum;
    }
}
