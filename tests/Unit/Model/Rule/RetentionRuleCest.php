<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\RetentionRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

class RetentionRuleCest
{
    public function anExpiredActivationStaysThirtyDays(UnitTester $I) : void
    {
        $now = new DateTimeImmutable('2030-06-15 12:00:00');

        $I->assertSame('2030-05-16 12:00:00', new RetentionRule()->activationsExpiredBefore($now)->format('Y-m-d H:i:s'));
    }
}
