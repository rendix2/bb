<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;

/**
 * The intervals between two writings of one user (flood, the same post twice). No collaborators, the instant and the interval come in.
 */
class FloodRule
{
    /**
     * What was written after this instant stands in the way of the next writing; what is exactly the interval old does not.
     */
    public function windowStart(DateTimeImmutable $now, int $intervalSeconds) : DateTimeImmutable
    {
        return $now->modify('-' . $intervalSeconds . ' seconds');
    }
}
