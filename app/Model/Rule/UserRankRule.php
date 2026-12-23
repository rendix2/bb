<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Entity\RankEntity;

/**
 * Which rank is shown at a user: the special rank given by the admin, else the highest rank his post count reaches. No collaborators,
 * the ranks come in.
 */
class UserRankRule
{
    /**
     * @param callable(): list<RankEntity> $ranksByPosts the ranks with a minimum, the highest first; asked only without a special rank (it is a query)
     */
    public function rankOf(?RankEntity $special, int $postCount, callable $ranksByPosts) : ?RankEntity
    {
        if ($special !== null) {
            return $special;
        }

        foreach ($ranksByPosts() as $rank) {
            if ($postCount >= (int) $rank->minPosts) {
                return $rank;
            }
        }

        return null;
    }
}
