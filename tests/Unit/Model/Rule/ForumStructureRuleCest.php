<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\ForumStructureRule;
use Tests\Support\UnitTester;

/**
 * ForumStructureRule: one place for a forum; only an empty category or forum is deleted.
 */
class ForumStructureRuleCest
{
    public function theForumHasExactlyOnePlace(UnitTester $I) : void
    {
        $rule = new ForumStructureRule();

        $I->assertTrue($rule->hasOnePlace(true, false));
        $I->assertTrue($rule->hasOnePlace(false, true));
        $I->assertFalse($rule->hasOnePlace(true, true));
        $I->assertFalse($rule->hasOnePlace(false, false));
    }

    public function onlyTheEmptyOneIsDeleted(UnitTester $I) : void
    {
        $rule = new ForumStructureRule();

        $I->assertTrue($rule->isCategoryDeletable(0, 0));
        $I->assertFalse($rule->isCategoryDeletable(1, 0));
        $I->assertFalse($rule->isCategoryDeletable(0, 1));
        $I->assertTrue($rule->isForumDeletable(0, 0));
        $I->assertFalse($rule->isForumDeletable(1, 0));
        $I->assertFalse($rule->isForumDeletable(0, 1));
    }
}
