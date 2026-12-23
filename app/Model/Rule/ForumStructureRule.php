<?php declare(strict_types=1);

namespace App\Model\Rule;

/**
 * How categories and forums may be arranged and when one may be deleted. No collaborators, the facts and counts come in.
 */
class ForumStructureRule
{
    /**
     * A forum belongs either to a category or to a parent forum, never to both and never to nothing.
     */
    public function hasOnePlace(bool $inCategory, bool $underForum) : bool
    {
        return $inCategory !== $underForum;
    }

    public function isCategoryDeletable(int $forums, int $subcategories) : bool
    {
        return $forums === 0 && $subcategories === 0;
    }

    public function isForumDeletable(int $topics, int $subforums) : bool
    {
        return $topics === 0 && $subforums === 0;
    }
}
