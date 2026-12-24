<?php declare(strict_types=1);

namespace Tests\Regression\Ordering;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: rows of a grid of the administration with the same value changed places, so a row could be on two pages or on none.
 * Cause: the grids sorted by a column that is not unique and had nothing to decide between equal values.
 * Fix: the sort callback of such a column ends with the id.
 * Found: 2026-12-22, by the audit of queries without an order
 * Fails without the fix: the row updated last comes last.
 */
class GridRowsWithEqualValuesKeepTheirOrderCest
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

    public function forumsWithTheSameSortOrder(RegressionTester $I) : void
    {
        $category = $this->category($I, 'Grid category', 1000);
        // before every forum of the fixtures, so that both are on the first page
        $older = $this->forum($I, $category, 'Grid older forum', -1000);
        $this->forum($I, $category, 'Grid newer forum', -1000);
        $older->description = 'moved';
        $I->em()->flush();
        $I->loginAsAdmin();

        $I->amOnPage('/admin.forum.list/');

        $source = $I->grabPageSource();
        $I->assertLessThan(strpos($source, 'Grid newer forum'), strpos($source, 'Grid older forum'));
    }

    public function categoriesWithTheSameSortOrder(RegressionTester $I) : void
    {
        $older = $this->category($I, 'Grid older category', -1000);
        $this->category($I, 'Grid newer category', -1000);
        $older->name = 'Grid older category moved';
        $I->em()->flush();
        $I->loginAsAdmin();

        $I->amOnPage('/admin.category.list/');

        $source = $I->grabPageSource();
        $I->assertLessThan(strpos($source, 'Grid newer category'), strpos($source, 'Grid older category moved'));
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
