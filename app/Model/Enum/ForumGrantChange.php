<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What saving a grant (or a moderation) of a forum does with its row.
 */
enum ForumGrantChange
{
    case None;
    case Create;
    case Update;
    case Delete;
}
