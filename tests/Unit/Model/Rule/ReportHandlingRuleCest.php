<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\ReportHandlingProblem;
use App\Model\Enum\ReportStatus;
use App\Model\Rule\ReportHandlingRule;
use LogicException;
use Tests\Support\UnitTester;

/**
 * ReportHandlingRule: an open report gets a result once; the note is counted in characters.
 */
class ReportHandlingRuleCest
{
    public function anOpenReportGetsResult(UnitTester $I) : void
    {
        $rule = new ReportHandlingRule();
        $result = $this->result();

        $I->assertNull($rule->problemOf(ReportStatus::Open, $result, 'ááá', 3));
        $I->assertSame(ReportHandlingProblem::NoteTooLong, $rule->problemOf(ReportStatus::Open, $result, 'áááá', 3));
        $I->assertSame(ReportHandlingProblem::NotResult, $rule->problemOf(ReportStatus::Open, ReportStatus::Open, '', 3));
        $I->assertSame(ReportHandlingProblem::AlreadyHandled, $rule->problemOf($result, $result, 'áááá', 3));
    }

    private function result() : ReportStatus
    {
        foreach (ReportStatus::cases() as $status) {
            if ($status->isResult()) {
                return $status;
            }
        }

        throw new LogicException('No result status.');
    }
}
