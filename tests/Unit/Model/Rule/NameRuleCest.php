<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\NameRule;
use Tests\Support\UnitTester;

class NameRuleCest
{
    public function theNameIsNotEmptyNorLongerThanTheLimit(UnitTester $I) : void
    {
        $rule = new NameRule();

        $I->assertFalse($rule->isValid('', 3));
        $I->assertTrue($rule->isValid('řřř', 3));
        $I->assertFalse($rule->isValid('řřřř', 3));
    }
}
