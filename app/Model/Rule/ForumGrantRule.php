<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\ForumGrantChange;

/**
 * The rows of the rights in a forum: a grant with nothing in it is not kept. No collaborators, the facts come in.
 */
class ForumGrantRule
{
    /**
     * A grant of permissions, of a group or of one user.
     */
    public function changeOfGrant(bool $isEmpty, bool $exists) : ForumGrantChange
    {
        if ($isEmpty) {
            return $exists ? ForumGrantChange::Delete : ForumGrantChange::None;
        }

        return $exists ? ForumGrantChange::Update : ForumGrantChange::Create;
    }

    /**
     * A moderation has nothing to change in its row: it is there or it is not.
     */
    public function changeOfModeration(bool $isModerator, bool $exists) : ForumGrantChange
    {
        if ($isModerator === $exists) {
            return ForumGrantChange::None;
        }

        return $isModerator ? ForumGrantChange::Create : ForumGrantChange::Delete;
    }
}
