<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Entity\ForumPermissions;
use App\Model\Enum\ForumPrivilege;

/**
 * The roles of a logged-in user for one forum, topic or post: his global roles plus the contextual ones. No collaborators: the flags,
 * the moderation and the state come in.
 */
class ForumRoleRule
{
    /**
     * @param list<string> $roles the global roles
     * @return list<string>
     */
    public function inForum(array $roles, ForumPermissions $flags, bool $moderator) : array
    {
        if ($moderator) {
            $roles[] = ForumPrivilege::ROLE_MODERATOR;
        }

        if ($flags->topicAdd) {
            $roles[] = ForumPrivilege::ROLE_TOPIC_ADDER;
        }

        return $roles;
    }

    /**
     * A locked topic takes replying and the rights of the author, not thanking.
     *
     * @param list<string> $roles the global roles
     * @return list<string>
     */
    public function inTopic(array $roles, ForumPermissions $flags, bool $moderator, bool $open, bool $author) : array
    {
        if ($moderator) {
            $roles[] = ForumPrivilege::ROLE_MODERATOR;
        }

        if ($flags->postAdd && $open) {
            $roles[] = ForumPrivilege::ROLE_REPLIER;
        }

        if ($flags->topicFastReply && $open) {
            $roles[] = ForumPrivilege::ROLE_FAST_REPLIER;
        }

        if ($flags->topicThank) {
            $roles[] = ForumPrivilege::ROLE_THANKER;
        }

        if ($author && $open && $flags->topicUpdate) {
            $roles[] = ForumPrivilege::ROLE_EDITOR;
        }

        if ($author && $open && $flags->topicDelete) {
            $roles[] = ForumPrivilege::ROLE_REMOVER;
        }

        return $roles;
    }

    /**
     * A locked topic or post takes the rights of the author (not of a moderator).
     *
     * @param list<string> $roles the global roles
     * @return list<string>
     */
    public function atPost(array $roles, ForumPermissions $flags, bool $moderator, bool $open, bool $author) : array
    {
        if ($moderator) {
            $roles[] = ForumPrivilege::ROLE_MODERATOR;
        }

        if ($author && $open && $flags->postUpdate) {
            $roles[] = ForumPrivilege::ROLE_EDITOR;
        }

        if ($author && $open && $flags->postDelete) {
            $roles[] = ForumPrivilege::ROLE_REMOVER;
        }

        return $roles;
    }
}
