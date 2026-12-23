<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\ReportHandlingProblem;
use App\Model\Enum\ReportStatus;
use Nette\Utils\Strings;

/**
 * What closes a report: a result, only once, with a note that fits. No collaborators.
 */
class ReportHandlingRule
{
    public function problemOf(ReportStatus $current, ReportStatus $new, string $note, int $noteMaxLength) : ?ReportHandlingProblem
    {
        if (!$new->isResult()) {
            return ReportHandlingProblem::NotResult;
        }

        if ($current !== ReportStatus::Open) {
            return ReportHandlingProblem::AlreadyHandled;
        }

        if (Strings::length($note) > $noteMaxLength) {
            return ReportHandlingProblem::NoteTooLong;
        }

        return null;
    }
}
