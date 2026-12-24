<?php declare(strict_types=1);

namespace Tests\Regression\Ordering;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: the index of the forum showed forums twice.
 * Cause: IndexPresenter wrote every forum back into the collection it was going through, under the key of its id.
 * Fix: the assignment is gone.
 * Found: 2026-12-22, by the audit of queries without an order
 * Fails without the fix: the link of a forum is on the page twice.
 */
class ForumsAreShownOnceOnTheIndexCest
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

    public function everyForumIsListedOnce(RegressionTester $I) : void
    {
        $category = $this->category($I, 'Once category', 1000);
        $forum = $this->forum($I, $category, 'Once forum', 1);
        $I->em()->clear();

        $I->amOnPage('/forum.index/');

        $I->assertSame(1, substr_count($I->grabPageSource(), '/forum.forum.view/' . $forum->uuid->toString()));
    }

    private function category(RegressionTester $I, string $name, int $sortOrder) : CategoryEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = $name;
        $category->sortOrder = $sortOrder;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);
        $I->em()->flush();

        return $category;
    }

    private function forum(RegressionTester $I, CategoryEntity $category, string $name, int $sortOrder) : ForumEntity
    {
        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = $name;
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = $sortOrder;
        $I->em()->persist($forum);
        $I->em()->flush();

        return $forum;
    }
}
