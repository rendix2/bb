<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Why a written username cannot be a recipient of a private message.
 */
enum PrivateMessageRecipientProblem
{
    /** no such account, or not an active one */
    case Unknown;
    /** the author himself */
    case Self;
}
