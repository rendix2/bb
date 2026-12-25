<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\CurrentPasswordResult;
use App\Model\Rule\CurrentPasswordRule;
use Tests\Support\UnitTester;

class CurrentPasswordRuleCest
{
    public function aBlockedAccountIsNotCompared(UnitTester $I) : void
    {
        $result = new CurrentPasswordRule()->decide(true, static fn () : bool => $I->fail('The password was compared.'));

        $I->assertSame(CurrentPasswordResult::Blocked, $result);
    }

    public function theRightAndTheWrongPassword(UnitTester $I) : void
    {
        $I->assertSame(CurrentPasswordResult::Correct, new CurrentPasswordRule()->decide(false, static fn () : bool => true));
        $I->assertSame(CurrentPasswordResult::Wrong, new CurrentPasswordRule()->decide(false, static fn () : bool => false));
    }
}
