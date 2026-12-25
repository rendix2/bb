<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The answer of App\Model\Rule\CurrentPasswordRule.
 */
enum CurrentPasswordResult
{
    case Correct;
    case Wrong;
    case Blocked;
}
