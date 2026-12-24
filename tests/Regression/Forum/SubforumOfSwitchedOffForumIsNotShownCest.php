<?php declare(strict_types=1);

namespace Tests\Regression\Forum;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Security\ForumVisibilityService;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Switching a category or a forum off takes its subforums too.
 *
 * Symptom: with a category switched off, a guest still saw the page and the rules of its subforums, a user could open "new topic"
 * there, and the search took them among the forums it may show; under a switched-off forum the subforums and their topics stayed whole.
 * Cause: only the forum itself was looked at, and a subforum has no category of its own.
 * Fix: `ForumReadableRule::isForumShown()` asks every forum up to the root and its category, and the list of visible forums asks the rule.
 * Found: 2026-12-24, by a test of which pages are refused when a forum or a category is switched off; the user decided the subforums
 * go with what is above them.
 * Fails without the fix: the page of the subforum is shown and its id is among the visible forums.
 */
class SubforumOfSwitchedOffForumIsNotShownCest
{
    public function _before(RegressionTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(RegressionTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function theSubforumIsRefused(RegressionTester $I) : void
    {
        $now = new DateTimeImmutable('-1 day');
        $em = $I->em();

        $category = new CategoryEntity($now);
        $category->name = 'Switched off category';
        $category->sortOrder = 1000;
        $category->active = false;
        $category->parent = null;
        $em->persist($category);

        $forum = new ForumEntity($now);
        $forum->name = 'Parent forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $em->persist($forum);

        $subforum = new ForumEntity($now);
        $subforum->name = 'Subforum';
        $subforum->description = null;
        $subforum->category = null;
        $subforum->parent = $forum;
        $subforum->active = true;
        $subforum->rules = null;
        $subforum->sortOrder = 1;
        $em->persist($subforum);
        $em->flush();

        $this->seeHidden($I, $subforum);

        // the category on again, the parent forum off
        $category->active = true;
        $forum->active = false;
        $em->flush();

        $this->seeHidden($I, $subforum);
    }

    private function seeHidden(RegressionTester $I, ForumEntity $subforum) : void
    {
        $I->seePageIsRefused('/forum.forum.view/' . $subforum->uuid->toString(), 404);
        $I->assertNotContains($subforum->id, $I->grabService(ForumVisibilityService::class)->visibleForumIds(null));
    }
}
