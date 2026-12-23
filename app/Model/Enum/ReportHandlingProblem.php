<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Why a report cannot be handled this way (`Model\Rule\ReportHandlingRule`).
 */
enum ReportHandlingProblem
{
    case NotResult;
    case AlreadyHandled;
    case NoteTooLong;
}
