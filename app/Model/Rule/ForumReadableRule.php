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
     * The forum is on and so is its category, where it has one of its own (a subforum has none).
     */
    public function isForumShown(ForumEntity $forum) : bool
    {
        return $forum->active && ($forum->category === null || $forum->category->active);
    }

    /**
     * The forum of the topic is on and so is the category of the topic.
     */
    public function isTopicShown(TopicEntity $topic) : bool
    {
        return $topic->forum->active && $topic->category->active;
    }
}
