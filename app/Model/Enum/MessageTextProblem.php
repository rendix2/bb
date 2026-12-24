<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Why a written text (a post, a private message) is refused.
 */
enum MessageTextProblem
{
    case TooShort;
    case TooLong;
}
