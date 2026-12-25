<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\CurrentPasswordResult;

/**
 * The current password asked again of a signed in user: a blocked account is not compared at all.
 */
class CurrentPasswordRule
{
    /**
     * @param callable(): bool $matches
     */
    public function decide(bool $blocked, callable $matches) : CurrentPasswordResult
    {
        if ($blocked) {
            return CurrentPasswordResult::Blocked;
        }

        if ($matches()) {
            return CurrentPasswordResult::Correct;
        }

        return CurrentPasswordResult::Wrong;
    }
}
