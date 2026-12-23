<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What is wrong with a ban an administrator writes (`Model\Rule\BanInputRule`).
 */
enum BanProblem
{
    case Email;
    case IpAddress;
    case Reason;
    case Expiry;
}
