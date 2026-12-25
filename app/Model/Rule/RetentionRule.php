<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;

/**
 * How long `app:cleanup` keeps what it deletes: the oldest instant that stays. A row older than the instant goes.
 * bb: only the accounts nobody activated are cleaned up (the template also throws away attempts, links, tokens and the geo IP cache).
 */
class RetentionRule
{
    /** an expired activation stays this long: without it a new activation e-mail cannot be asked for */
    private const string ACTIVATIONS = '-30 days';

    public function activationsExpiredBefore(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify(self::ACTIVATIONS);
    }
}
