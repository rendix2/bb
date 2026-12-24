<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\GroupEntity;
use App\Model\Entity\GroupModeratorEntity;
use App\Model\Entity\UserGroupMemberEntity;
use App\Model\Entity\UserModeratorEntity;
use App\Model\Service\UserProfileService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The profile names the forums a user moderates by himself and through his groups, only those the viewer may read; its pages carry
 * their counts.
 *
 * Target: app/Model/Service/UserProfileService.php
 * Missed because: no test had a moderating group or a moderated forum hidden from the viewer
 * Found: 2026-12-24 by `make infection`
 */
class UserProfileServiceCest
{
    public function theModeratedForumsAreThoseTheViewerMayRead(MutationTester $I) : void
    {
        $user = $I->createUser('mutprofile');
        $group = new GroupEntity(new DateTimeImmutable());
        $group->name = 'Mutation profile ' . $user->username;
        $I->em()->persist($group);
        $member = new UserGroupMemberEntity(new DateTimeImmutable());
        $member->group = $group;
        $member->user = $user;
        $I->em()->persist($member);

        $own = $this->forum($I, 'Mutation A own', true);
        $byGroup = $this->forum($I, 'Mutation B group', true);
        $hidden = $this->forum($I, 'Mutation C hidden', false);
        $this->forum($I, 'Mutation D of nobody', true);

        foreach ([$own, $hidden] as $forum) {
            $moderator = new UserModeratorEntity(new DateTimeImmutable());
            $moderator->user = $user;
            $moderator->forum = $forum;
            $I->em()->persist($moderator);
        }

        foreach ([$own, $byGroup] as $forum) {
            $moderator = new GroupModeratorEntity(new DateTimeImmutable());
            $moderator->group = $group;
            $moderator->forum = $forum;
            $I->em()->persist($moderator);
        }

        $I->em()->flush();

        $forums = $I->grabService(UserProfileService::class)->moderatedForums($user, null);

        $I->assertSame([$own->id, $byGroup->id], array_map(static fn (ForumEntity $forum) : int => $forum->id, $forums));
    }

    public function thePagesCarryTheirCounts(MutationTester $I) : void
    {
        $service = $I->grabService(UserProfileService::class);
        $user = $I->createUser('mutprofile');
        $this->forum($I, 'Mutation empty', true);

        $I->assertSame(
            [
                'posts' => 0,
                'topics' => 0,
                'thanks' => 0,
            ],
            $service->counts($user, null),
        );

        $empty = [
            'count' => 0,
            'items' => [],
        ];
        $I->assertSame($empty, $service->postsPage($user, null, 0, 10));
        $I->assertSame($empty, $service->topicsPage($user, null, 0, 10));
        $I->assertSame($empty, $service->thanksPage($user, null, 0, 10));
    }

    private function forum(MutationTester $I, string $name, bool $active) : ForumEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Category of ' . $name;
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = $name;
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = $active;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);
        $I->em()->flush();

        return $forum;
    }
}
