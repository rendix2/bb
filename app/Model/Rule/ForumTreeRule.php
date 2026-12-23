<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Entity\ForumEntity;

/**
 * The tree of forums: whether a forum lies in the subtree of another. No collaborators, the parents come with the entities.
 */
class ForumTreeRule
{
    /**
     * Is $candidate the forum itself or one of its subforums (it cannot become its parent)? A cycle in the data ends the walk.
     */
    public function isInSubtree(ForumEntity $forum, ForumEntity $candidate) : bool
    {
        $node = $candidate;
        $seen = [];

        while ($node !== null && !in_array($node->id, $seen, true)) {
            if ($node->id === $forum->id) {
                return true;
            }

            $seen[] = $node->id;
            $node = $node->parent;
        }

        return false;
    }
}
