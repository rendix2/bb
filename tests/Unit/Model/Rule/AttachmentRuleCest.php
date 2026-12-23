<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\AttachmentProblem;
use App\Model\Rule\AttachmentRule;
use Tests\Support\UnitTester;

/**
 * AttachmentRule: the count and the size may reach the limit, not exceed it; the upload, then the size, then the type.
 */
class AttachmentRuleCest
{
    public function theLimitsMayBeReached(UnitTester $I) : void
    {
        $rule = new AttachmentRule();

        $I->assertFalse($rule->isTooMany(3, 3));
        $I->assertTrue($rule->isTooMany(4, 3));
        $I->assertNull($rule->problemOf(true, 100, 'image/png', 100, ['image/png' => 'png']));
        $I->assertSame(AttachmentProblem::Size, $rule->problemOf(true, 101, 'image/png', 100, ['image/png' => 'png']));
    }

    public function theFirstProblemIsReported(UnitTester $I) : void
    {
        $rule = new AttachmentRule();

        $I->assertSame(AttachmentProblem::Upload, $rule->problemOf(false, 101, 'text/html', 100, []));
        $I->assertSame(AttachmentProblem::Size, $rule->problemOf(true, 101, 'text/html', 100, []));
        $I->assertSame(AttachmentProblem::Type, $rule->problemOf(true, 1, 'text/html', 100, ['image/png' => 'png']));
    }
}
