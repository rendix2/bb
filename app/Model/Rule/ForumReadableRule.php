<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Entity\ForumEntity;
use App\Model\Entity\TopicEntity;

/**
 * Whether the pages of a forum or of a topic exist, by what is switched off. No collaborators, the flags come with the entities.
 * The rights of the viewer are not asked here, that is ForumPermissionService.
 */
class ForumReadableRule
{
    /**
     * The forum and every forum above it is on and so is the category of each that has one (a subforum has none, its root forum has): a
     * switched-off forum or category takes all its subforums. A cycle in the data ends the walk.
     */
    public function isForumShown(ForumEntity $forum) : bool
    {
        $node = $forum;
        $seen = [];

        while ($node !== null && !in_array($node, $seen, true)) {
            if (!$node->active || ($node->category !== null && !$node->category->active)) {
                return false;
            }

            $seen[] = $node;
            $node = $node->parent;
        }

        return true;
    }

    /**
     * The forum of the topic is shown and the category of the topic is on.
     */
    public function isTopicShown(TopicEntity $topic) : bool
    {
        return $this->isForumShown($topic->forum) && $topic->category->active;
    }
}
