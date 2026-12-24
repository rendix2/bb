<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\FloodRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

class FloodRuleCest
{
    public function theWindowStartsTheIntervalBeforeNow(UnitTester $I) : void
    {
        $now = new DateTimeImmutable('2030-01-01 12:00:00 UTC');

        $I->assertEquals(new DateTimeImmutable('2030-01-01 11:59:40 UTC'), new FloodRule()->windowStart($now, 20));
        $I->assertEquals($now, new FloodRule()->windowStart($now, 0));
    }
}
