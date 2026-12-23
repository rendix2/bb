<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\BanProblem;
use App\Model\Rule\BanInputRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * BanInputRule: a target, a valid e-mail and address, a reason, an expiry in the future - in this order.
 */
class BanInputRuleCest
{
    public function anyOfTheThreeIsTarget(UnitTester $I) : void
    {
        $rule = new BanInputRule();

        $I->assertFalse($rule->hasTarget(null, null, null));
        $I->assertTrue($rule->hasTarget('a', null, null));
        $I->assertTrue($rule->hasTarget(null, 'a@example.com', null));
        $I->assertTrue($rule->hasTarget(null, null, '127.0.0.1'));
    }

    public function theFirstProblemIsReported(UnitTester $I) : void
    {
        $rule = new BanInputRule();
        $now = new DateTimeImmutable('2030-01-01 12:00:00');

        $I->assertNull($rule->problemOf(null, null, 'spam', null, $now));
        $I->assertNull($rule->problemOf('a@example.com', '::1', 'spam', $now->modify('+1 second'), $now));
        $I->assertSame(BanProblem::Email, $rule->problemOf('no address', 'no address', '', $now, $now));
        $I->assertSame(BanProblem::Email, $rule->problemOf(str_repeat('a', 501) . '@example.com', null, 'spam', null, $now));
        $I->assertSame(BanProblem::IpAddress, $rule->problemOf(null, '256.0.0.1', '', $now, $now));
        $I->assertSame(BanProblem::Reason, $rule->problemOf(null, null, '', $now, $now));
        $I->assertSame(BanProblem::Expiry, $rule->problemOf(null, null, 'spam', $now, $now));
    }
}
