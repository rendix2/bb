<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\PollRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * PollRule: the author of an unlocked topic or a moderator adds a poll; a poll is open before its end.
 */
class PollRuleCest
{
    public function whoMayAddThePoll(UnitTester $I) : void
    {
        $rule = new PollRule();
        $no = static fn () : bool => false;
        $yes = static fn () : bool => true;

        $I->assertTrue($rule->mayAdd(true, false, $no));
        $I->assertFalse($rule->mayAdd(true, true, $no));
        $I->assertFalse($rule->mayAdd(false, false, $no));
        $I->assertTrue($rule->mayAdd(true, true, $yes));
        $I->assertTrue($rule->mayAdd(false, false, $yes));
    }

    public function thePollIsOpenBeforeItsEnd(UnitTester $I) : void
    {
        $rule = new PollRule();
        $end = new DateTimeImmutable('2030-01-01 12:00:00.000000');

        $I->assertTrue($rule->isOpen(null, $end));
        $I->assertTrue($rule->isOpen($end, new DateTimeImmutable('2030-01-01 11:59:59.999999')));
        $I->assertFalse($rule->isOpen($end, $end));
        $I->assertFalse($rule->isOpen($end, new DateTimeImmutable('2030-01-01 12:00:00.000001')));
    }
}
