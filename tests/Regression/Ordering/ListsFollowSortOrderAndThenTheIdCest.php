<?php declare(strict_types=1);

namespace Tests\Regression\Ordering;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: forums and categories changed places between two views of the same page.
 * Cause: the forums of a category (the index) came without any order, and lists ordered by sortOrder alone had nothing to
 *        decide between equal values: PostgreSQL returns such rows in the order it happens to read them.
 * Fix: #[OrderBy] on CategoryEntity::$forums and the id as the last order of every list by sortOrder.
 * Found: 2026-12-22, by the audit of queries without an order
 * Fails without the fix: the row updated last comes last, not in the order of sortOrder and id.
 */
class ListsFollowSortOrderAndThenTheIdCest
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

    public function forumsOfCategoryFollowTheirSortOrder(RegressionTester $I) : void
    {
        $category = $this->category($I, 'Sorted category', 1000);
        $second = $this->forum($I, $category, 'Second forum', 2);
        $first = $this->forum($I, $category, 'First forum', 1);
        $I->em()->clear();

        $I->amOnPage('/forum.index/');

        $this->seeInOrder($I, [$first->uuid->toString(), $second->uuid->toString()]);
    }

    public function equalSortOrderIsDecidedByTheId(RegressionTester $I) : void
    {
        $category = $this->category($I, 'Equal category', 1000);
        $older = $this->forum($I, $category, 'Older forum', 1);
        $newer = $this->forum($I, $category, 'Newer forum', 1);
        $olderCategory = $this->category($I, 'Older equal category', 1001);
        $newerCategory = $this->category($I, 'Newer equal category', 1001);
        // an updated row moves to the end of the table: without a last order it comes out last
        $older->description = 'moved';
        $olderCategory->sortOrder = 1001;
        $olderCategory->name = 'Older equal category, moved';
        $I->em()->flush();
        $I->em()->clear();

        $I->amOnPage('/forum.category.view/' . $category->uuid->toString());
        $this->seeInOrder($I, [$older->uuid->toString(), $newer->uuid->toString()]);

        $I->amOnPage('/forum.index/');
        $this->seeInOrder($I, [$olderCategory->uuid->toString(), $newerCategory->uuid->toString()]);
    }

    /**
     * @param list<string> $parts
     */
    private function seeInOrder(RegressionTester $I, array $parts) : void
    {
        $source = $I->grabPageSource();
        $positions = [];

        foreach ($parts as $part) {
            $position = strpos($source, $part);
            $I->assertNotFalse($position, $part . ' is not on the page');
            $positions[] = $position;
        }

        $sorted = $positions;
        sort($sorted);
        $I->assertSame($sorted, $positions);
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
