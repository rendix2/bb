<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\ForumGrantChange;
use App\Model\Rule\ForumGrantRule;
use Tests\Support\UnitTester;

class ForumGrantRuleCest
{
    public function theEmptyGrantIsNotKept(UnitTester $I) : void
    {
        $rule = new ForumGrantRule();

        $I->assertSame(ForumGrantChange::None, $rule->changeOfGrant(true, false));
        $I->assertSame(ForumGrantChange::Delete, $rule->changeOfGrant(true, true));
        $I->assertSame(ForumGrantChange::Create, $rule->changeOfGrant(false, false));
        $I->assertSame(ForumGrantChange::Update, $rule->changeOfGrant(false, true));
    }

    public function theModerationIsThereOrNot(UnitTester $I) : void
    {
        $rule = new ForumGrantRule();

        $I->assertSame(ForumGrantChange::None, $rule->changeOfModeration(false, false));
        $I->assertSame(ForumGrantChange::None, $rule->changeOfModeration(true, true));
        $I->assertSame(ForumGrantChange::Create, $rule->changeOfModeration(true, false));
        $I->assertSame(ForumGrantChange::Delete, $rule->changeOfModeration(false, true));
    }
}
