<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Why a new poll is refused.
 */
enum PollInputProblem
{
    case Question;
    case Answers;
}
